<?php

namespace App\Livewire;

use App\Ldap\Community;
use App\Livewire\Concerns\AsksForTermsOnRegistration;
use App\Livewire\Concerns\LowercasesIdentifiers;
use App\Models\Invitation;
use App\Models\RealmBranding;
use App\Models\RoleMembership;
use App\Rules\UniqueEmail;
use App\Support\Accounts\LdapAccountRegistrar;
use App\Support\CommitteeWelcomeMailer;
use App\Support\Sync\RoleMembershipLdapSync;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rules\Password;
use LdapRecord\LdapRecordException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Throwable;

class AcceptInvitation extends Component
{
    use AsksForTermsOnRegistration;
    use LowercasesIdentifiers;

    #[Locked]
    public string $realm_uid;

    #[Locked]
    public int $invitation_id;

    #[Locked]
    public string $email;

    #[Validate('required|string|max:255')]
    public string $first_name = '';

    #[Validate('required|string|max:255')]
    public string $last_name = '';

    #[Validate('required|string|min:3|max:255|regex:/^[0-9a-z_\-\.]*\z/')]
    public string $username = '';

    #[Validate]
    public string $password = '';

    #[Validate]
    public string $password_confirmation = '';

    /**
     * The `signed` middleware already guarantees realm/invitation/hash
     * weren't tampered with and haven't expired (they're all part of the
     * signature), but the checks below are repeated anyway - the same
     * redundancy Laravel's own VerifyEmailController applies to its
     * signed id/hash - so a stale or already-used link still gets a clean
     * 404/403 here rather than relying solely on the signature layer.
     */
    public function mount(Community $realm, Invitation $invitation, string $hash): void
    {
        abort_if($realm->isAdminRealm(), 404);
        abort_unless(hash_equals(sha1($invitation->email), $hash), 403);
        abort_unless($invitation->realm === $realm->getShortCode(), 404);
        abort_if($invitation->accepted_at !== null, 404);

        $this->realm_uid = $realm->getShortCode();
        $this->invitation_id = $invitation->id;
        $this->email = $invitation->email;
        $this->rememberTermsVersion();

        $localPart = explode('@', $this->email)[0];
        $this->username = mb_strtolower(str_replace(['-', '_', '.'], '', $localPart));
    }

    /** @return array<string, mixed> */
    protected function rules(): array
    {
        return [
            'email' => [
                new UniqueEmail(Community::findOrFailByUid($this->realm_uid)),
            ],
            'password' => [
                'required',
                Password::default(),
                'confirmed',
            ],
        ];
    }

    public function render(): View
    {
        $branding = RealmBranding::forRealm($this->realm_uid);

        return view('livewire.accept-invitation', ['branding' => $branding, 'termsContent' => $this->termsContent()])
            ->layout('layouts.guest', ['branding' => $branding])
            ->title(__('invitations.accept_title'));
    }

    public function save(): ?RedirectResponse
    {
        $this->validate();
        $this->validateTerms();

        $community = Community::findOrFailByUid($this->realm_uid);

        // Claimed in one conditional update, so of two concurrent submissions only one creates an account
        $claimed = Invitation::whereKey($this->invitation_id)
            ->where('realm', $this->realm_uid)
            ->whereNull('accepted_at')
            ->update(['accepted_at' => now()]);
        abort_if($claimed === 0, 404);

        $invitation = Invitation::findOrFail($this->invitation_id);

        try {
            $eloquentUser = resolve(LdapAccountRegistrar::class)->register(
                $community,
                $this->username,
                $this->first_name,
                $this->last_name,
                $invitation->email,
                $this->password,
            );
        } catch (Throwable $throwable) {
            // no account, so the link stays usable for another try
            $invitation->update(['accepted_at' => null]);

            if (! $throwable instanceof LdapRecordException) {
                throw $throwable;
            }

            report($throwable);
            $this->addError('username', $throwable->getDetailedError()?->getErrorMessage() ?? __('user.error.registration_failed'));

            return null;
        }

        $eloquentUser->markEmailAsVerified();
        $this->recordTermsAcceptance($this->username);

        foreach ($invitation->roleSelections as $selection) {
            $membership = RoleMembership::create([
                'role_cn' => $selection->role_cn,
                'committee_dn' => $selection->committee_dn,
                'realm' => $this->realm_uid,
                'username' => $this->username,
                'from' => today(),
            ]);
            $membership->recordAction('created');
            resolve(RoleMembershipLdapSync::class)->sync($membership);
            resolve(CommitteeWelcomeMailer::class)->send($membership);
        }

        // the inviting person is the actor of invitation.created
        $invitation->recordAction('accepted', ['person' => $eloquentUser->uid]);

        return to_route('realm.login', ['realm' => $this->realm_uid])->with('status', __('invitations.accept_success'));
    }
}
