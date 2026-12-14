<?php

namespace App\Livewire\Tools;

use App\Ldap\Committee;
use App\Ldap\Community;
use App\Ldap\Dn;
use App\Livewire\Concerns\LowercasesIdentifiers;
use App\Models\Invitation;
use App\Models\InvitationRoleSelection;
use App\Models\User;
use App\Rules\NoPendingInvitation;
use App\Rules\UniqueEmail;
use App\Support\Accounts\InvitationMailer;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Validate;
use Livewire\Component;

class InviteUser extends Component
{
    use LowercasesIdentifiers;

    #[Locked]
    public string $uid;

    #[Validate]
    public string $email = '';

    public string $selected_committee_dn = '';

    public string $selected_role_dn = '';

    // Bumped on committee change so Flux rebuilds the role field and re-checks its "no results" hint.
    public int $roleFieldKey = 0;

    /** @var array<string, array{committee_dn: string, role_cn: string, label: string}> keyed by "{committee_dn}|{role_cn}" */
    #[Locked]
    public array $queuedRoleSelections = [];

    public function mount(Community $realm): void
    {
        $this->uid = $realm->getFirstAttribute('ou');
    }

    /** @return array<string, mixed> */
    protected function rules(): array
    {
        $community = Community::findOrFailByUid($this->uid);

        return [
            'email' => [
                'required',
                'email',
                new UniqueEmail($community),
                new NoPendingInvitation($this->uid),
            ],
        ];
    }

    public function render(): View
    {
        $committees = Committee::fromCommunity($this->uid)->recursive()->get();

        $roles = collect();
        if (! empty($this->selected_committee_dn)) {
            $roles = Committee::findInRealm($this->uid, $this->selected_committee_dn)?->roles()->get() ?? collect();
        }

        return view('livewire.tools.invite-user', [
            'committees' => $committees,
            'roles' => $roles,
        ])->title(__('tools.invite_user_headline'));
    }

    public function updatedSelectedCommitteeDn(): void
    {
        $this->reset('selected_role_dn');
        $this->roleFieldKey++;
    }

    /**
     * Adds the currently selected committee+role pair to the queue that
     * save() will turn into InvitationRoleSelection rows - lets the admin
     * build up any number of Gremien/Rollen combinations (not just roles
     * within a single committee) before sending the invitation.
     */
    public function addRoleSelection(): void
    {
        if (empty($this->selected_committee_dn) || empty($this->selected_role_dn)) {
            return;
        }

        $committee = Committee::findInRealm($this->uid, $this->selected_committee_dn);

        if (! $committee) {
            $this->reset('selected_committee_dn', 'selected_role_dn');

            return;
        }

        // The role select is only ever populated from this exact committee's
        // own roles() (see render()), but the submitted value is still
        // client-controlled - confirm it actually resolves to one of them
        // rather than trusting the DN string as-is.
        $role = $committee->roles()->get()->first(fn ($role): bool => $role->getDn() === $this->selected_role_dn);

        if (! $role) {
            $this->addError('selected_role_dn', __('tools.invalid_role_selection'));

            return;
        }

        $roleCn = (string) $role->getFirstAttribute('cn');
        $key = Dn::of($committee).'|'.$roleCn;

        if (isset($this->queuedRoleSelections[$key])) {
            $this->addError('selected_role_dn', __('tools.role_already_added'));

            return;
        }

        $committeeLabel = $committee->getFirstAttribute('description') ?: $committee->getFirstAttribute('ou');
        $roleLabel = $role->getFirstAttribute('description') ?: $roleCn;

        $this->queuedRoleSelections[$key] = [
            'committee_dn' => Dn::of($committee),
            'role_cn' => $roleCn,
            'label' => "{$committeeLabel} › {$roleLabel}",
        ];

        $this->reset('selected_role_dn');
    }

    public function removeRoleSelection(string $key): void
    {
        unset($this->queuedRoleSelections[$key]);
    }

    public function save(): ?RedirectResponse
    {
        $this->validate();

        $community = Community::findOrFailByUid($this->uid);
        $this->authorize('tools', $community);

        // resolved again, as a role may have gone since it was queued
        $selections = [];
        foreach ($this->queuedRoleSelections as $selection) {
            $role = Committee::findRoleInRealm($this->uid, $selection['committee_dn'], $selection['role_cn']);
            if ($role === null) {
                $this->addError('selected_role_dn', __('tools.invalid_role_selection'));

                return null;
            }

            $selections[] = ['committee_dn' => Dn::parentOf($role), 'role_cn' => (string) $role->getFirstAttribute('cn')];
        }

        $invitation = Invitation::create([
            'realm' => $this->uid,
            'email' => $this->email,
            'invited_by_username' => User::current()->username,
            'expires_at' => Invitation::freshExpiry(),
        ]);

        foreach ($selections as $selection) {
            InvitationRoleSelection::create(['invitation_id' => $invitation->id, ...$selection]);
        }

        $invitation->recordAction('created', $invitation->activityLogAttributes());
        resolve(InvitationMailer::class)->send($invitation, $community);

        Flux::toast(variant: 'success', text: __('tools.invitation_sent', ['email' => $invitation->email]));

        return to_route('tools.invitations', ['realm' => $this->uid]);
    }
}
