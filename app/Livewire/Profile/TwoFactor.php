<?php

namespace App\Livewire\Profile;

use App\Ldap\Community;
use App\Ldap\User;
use App\Livewire\Concerns\EnrollsTwoFactor;
use App\Models\User as EloquentUser;
use App\Support\Auth\Totp;
use App\Support\Auth\TwoFactorEnforcement;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The person themselves sets up or removes their TOTP token here; realm
 * admins and superadmins visiting someone else's page can only reset it.
 */
class TwoFactor extends Component
{
    use EnrollsTwoFactor;

    #[Locked]
    public string $realm_uid;

    #[Locked]
    public string $currentUsername;

    public function mount(Community $realm, string $username): void
    {
        $this->authorize('manageProfile', [User::class, $realm, $username]);
        $this->realm_uid = $realm->getShortCode();
        $this->currentUsername = $username;
        // a setup left open in an earlier visit starts over
        session()->forget($this->pendingSecretKey());
    }

    public function startEnrollment(): void
    {
        $this->ensureIsSelf();
        abort_if($this->findLdapUser()->hasTotp(), 409);

        $this->createPendingSecret();
        $this->reset('password', 'code', 'enrollmentStep');
        $this->resetErrorBag();
        Flux::modal('set-up-two-factor')->show();
    }

    public function cancelEnrollment(): void
    {
        session()->forget($this->pendingSecretKey());
        $this->reset('password', 'code', 'enrollmentStep');
        $this->resetErrorBag();
    }

    public function disable(): void
    {
        $this->ensureIsSelf();
        abort_if(TwoFactorEnforcement::isMandatoryFor($this->realm_uid, $this->findLdapUser()), 403);

        $this->validate([
            'password' => ['required', 'string'],
            'code' => ['required', 'string'],
        ]);

        if ($this->isThrottled('code')) {
            return;
        }

        $ldapUser = $this->findLdapUser();

        if (! Totp::isWellFormed($this->code) || ! $ldapUser->checkPassword($this->password.$this->code)) {
            $this->failAttempt('code', __('auth.two_factor_failed'));

            return;
        }

        RateLimiter::clear($this->throttleKey());
        $ldapUser->disableTotp();
        $ldapUser->recordAction('profile.two_factor_disabled', $this->realm_uid);
        $this->notifyPerson($ldapUser, 'disabled');
        TwoFactorEnforcement::forgetEnrolled(session()->driver());
        $this->reset('password', 'code');

        Flux::modal('disable-two-factor')->close();
        Flux::toast(variant: 'success', text: __('profile.two_factor.disabled'));
    }

    /** For a person who lost their device; ends their sessions so a required setup applies at once. */
    public function resetForPerson(): void
    {
        abort_if($this->isSelf(), 403);
        $this->authorize('manageProfile', [User::class, Community::findOrFailByUid($this->realm_uid), $this->currentUsername]);

        $ldapUser = $this->findLdapUser();
        $ldapUser->disableTotp();
        $ldapUser->recordAction('profile.two_factor_reset', $this->realm_uid, actor: EloquentUser::current());
        $this->notifyPerson($ldapUser, 'reset');
        $this->destroySessions(exceptCurrent: false);

        Flux::modal('reset-two-factor')->close();
        Flux::toast(variant: 'success', text: __('profile.two_factor.reset_done'));
    }

    public function render(): View
    {
        $ldapUser = $this->findLdapUser();

        return view('livewire.profile.otp', [
            'enabled' => $ldapUser->hasTotp(),
            'isSelf' => $this->isSelf(),
            'mandatory' => TwoFactorEnforcement::isMandatoryFor($this->realm_uid, $ldapUser),
            ...$this->enrollmentViewData(),
        ]);
    }

    protected function afterEnrollmentUrl(): string
    {
        return route('profile.account', ['realm' => $this->realm_uid, 'username' => $this->currentUsername]);
    }
}
