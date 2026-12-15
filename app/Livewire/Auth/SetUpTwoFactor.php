<?php

namespace App\Livewire\Auth;

use App\Enums\TwoFactorMode;
use App\Ldap\Community;
use App\Livewire\Concerns\EnrollsTwoFactor;
use App\Models\RealmBranding;
use App\Models\RealmSecuritySetting;
use App\Models\User;
use App\Providers\RouteServiceProvider;
use App\Support\Auth\TwoFactorEnforcement;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Where enforcement sends people who still have to set up two-factor authentication. */
class SetUpTwoFactor extends Component
{
    use EnrollsTwoFactor;

    #[Locked]
    public string $realm_uid;

    #[Locked]
    public string $currentUsername;

    public function mount(Community $realm): void
    {
        $user = User::current();
        $this->realm_uid = $user->realm ?? $realm->getShortCode();
        $this->currentUsername = $user->username;

        if (! TwoFactorEnforcement::requiresEnrollment($user, session()->driver())) {
            $this->redirectIntended(RouteServiceProvider::home($this->realm_uid));

            return;
        }

        if ($realm->getShortCode() !== $this->realm_uid) {
            $this->redirectRoute('two-factor.setup', ['realm' => $this->realm_uid]);

            return;
        }

        // kept across reloads, the person may have scanned it already
        if ($this->pendingSecret() === null) {
            $this->createPendingSecret();
        }
    }

    public function render(): View
    {
        $branding = RealmBranding::forRealm($this->realm_uid);

        return view('livewire.auth.set-up-two-factor', [
            'branding' => $branding,
            'requiredNotice' => __(RealmSecuritySetting::twoFactorModeFor($this->realm_uid) === TwoFactorMode::RequiredForStaff
                ? 'profile.two_factor.required_notice_staff'
                : 'profile.two_factor.required_notice'),
            ...$this->enrollmentViewData(),
        ])
            ->layout('layouts.guest', ['branding' => $branding])
            ->title(__('profile.two_factor.set_up_title'));
    }

    protected function afterEnrollmentUrl(): string
    {
        return RouteServiceProvider::home($this->realm_uid);
    }
}
