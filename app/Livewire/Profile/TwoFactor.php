<?php

namespace App\Livewire\Profile;

use App\Enums\TwoFactorMode;
use App\Ldap\Community;
use App\Ldap\User;
use App\Models\RealmSecuritySetting;
use App\Models\User as EloquentUser;
use App\Notifications\TwoFactorChanged;
use App\Support\Totp;
use App\Support\TwoFactorEnforcement;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The person themselves sets up or removes their TOTP token here; realm
 * admins and superadmins visiting someone else's page can only reset it.
 */
class TwoFactor extends Component
{
    #[Locked]
    public string $realm_uid;

    #[Locked]
    public string $currentUsername;

    public string $password = '';

    public string $code = '';

    public function mount(Community $realm, string $username): void
    {
        $this->authorize('manageProfile', [User::class, $realm, $username]);
        $this->realm_uid = $realm->getShortCode();
        $this->currentUsername = $username;
    }

    public function startEnrollment(): void
    {
        $this->ensureIsSelf();
        abort_if($this->findLdapUser()->hasTotp(), 409);

        session()->put($this->pendingSecretKey(), Crypt::encryptString(Totp::generateSecret()));
        $this->reset('password', 'code');
    }

    public function cancelEnrollment(): void
    {
        session()->forget($this->pendingSecretKey());
        $this->reset('password', 'code');
        $this->resetErrorBag();
    }

    public function confirmEnrollment(): void
    {
        $this->ensureIsSelf();
        $secret = $this->pendingSecret();
        abort_if($secret === null, 409);

        $this->validate([
            'password' => ['required', 'string'],
            'code' => ['required', 'string'],
        ]);

        if (! Totp::verify($secret, $this->code)) {
            $this->addError('code', __('profile.two_factor.invalid_code'));

            return;
        }

        $ldapUser = $this->findLdapUser();

        if (! $ldapUser->checkPassword($this->password)) {
            $this->addError('password', __('auth.password'));

            return;
        }

        $ldapUser->enableTotp($secret);
        $ldapUser->recordAction('profile.two_factor_enabled', $this->realm_uid);
        $this->notifyPerson($ldapUser, 'enabled');

        session()->forget($this->pendingSecretKey());
        TwoFactorEnforcement::markEnrolled(session()->driver());
        $this->destroySessions(exceptCurrent: true);
        $this->reset('password', 'code');

        Flux::toast(variant: 'success', text: __('profile.two_factor.enabled'));

        // Back to where the enforcement middleware interrupted, if it did.
        $this->redirectIntended(route('profile.otp', ['realm' => $this->realm_uid, 'username' => $this->currentUsername]));
    }

    public function disable(): void
    {
        $this->ensureIsSelf();
        abort_if(TwoFactorEnforcement::isMandatoryFor($this->realm_uid, $this->findLdapUser()), 403);

        $this->validate([
            'password' => ['required', 'string'],
            'code' => ['required', 'string'],
        ]);

        $ldapUser = $this->findLdapUser();

        if (! Totp::isWellFormed($this->code) || ! $ldapUser->checkPassword($this->password.$this->code)) {
            $this->addError('code', __('auth.two_factor_failed'));

            return;
        }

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
        $mandatory = TwoFactorEnforcement::isMandatoryFor($this->realm_uid, $ldapUser);
        $secret = $this->isSelf() ? $this->pendingSecret() : null;
        $community = Community::findOrFailByUid($this->realm_uid);
        $uri = $secret !== null
            ? Totp::provisioningUri($secret, $community->description[0] ?? $this->realm_uid, $this->currentUsername)
            : null;

        return view('livewire.profile.otp', [
            'givenName' => $ldapUser->getFirstAttribute('givenName'),
            'sn' => $ldapUser->getFirstAttribute('sn'),
            'enabled' => $ldapUser->hasTotp(),
            'isSelf' => $this->isSelf(),
            'mandatory' => $mandatory,
            'mustEnroll' => $this->isSelf() && ! $ldapUser->hasTotp() && $mandatory,
            'requiredNotice' => __(RealmSecuritySetting::twoFactorModeFor($this->realm_uid) === TwoFactorMode::RequiredForStaff
                ? 'profile.two_factor.required_notice_staff'
                : 'profile.two_factor.required_notice'),
            'secret' => $secret !== null ? trim(chunk_split(Totp::base32($secret), 4, ' ')) : null,
            'qrCode' => $uri !== null ? Totp::qrCodeSvg($uri) : null,
        ])->title(__('profile.two_factor.title'));
    }

    private function isSelf(): bool
    {
        $user = auth()->user();

        return $user instanceof EloquentUser
            && $user->username === $this->currentUsername
            && $user->realm === $this->realm_uid;
    }

    private function ensureIsSelf(): void
    {
        abort_unless($this->isSelf(), 403);
    }

    private function findLdapUser(): User
    {
        return User::query()
            ->in(Community::findOrFailByUid($this->realm_uid)->peopleDn())
            ->where('uid', '=', $this->currentUsername)
            ->first() ?? abort(404);
    }

    private function pendingSecretKey(): string
    {
        return 'two_factor_pending_secret.'.$this->realm_uid.'.'.$this->currentUsername;
    }

    private function pendingSecret(): ?string
    {
        $encrypted = session($this->pendingSecretKey());

        return is_string($encrypted) ? Crypt::decryptString($encrypted) : null;
    }

    /** @param  'enabled'|'disabled'|'reset'  $change */
    private function notifyPerson(User $ldapUser, string $change): void
    {
        $email = $ldapUser->getFirstAttribute('mail');

        if (! is_string($email) || $email === '') {
            return;
        }

        $notification = new TwoFactorChanged(
            $change,
            (string) $ldapUser->getFirstAttribute('givenName'),
            Community::findOrFailByUid($this->realm_uid)->getLongName(),
            route('profile.otp', ['realm' => $this->realm_uid, 'username' => $this->currentUsername]),
        );

        // Deferred - QUEUE_CONNECTION is "sync" with no worker.
        dispatch(fn () => Notification::route('mail', $email)->notify($notification))->afterResponse();
    }

    private function destroySessions(bool $exceptCurrent): void
    {
        $user = EloquentUser::where('username', $this->currentUsername)->where('realm', $this->realm_uid)->first();

        if ($user === null) {
            return;
        }

        $sessionIds = DB::table('sessions')
            ->where('user_id', $user->id)
            ->when($exceptCurrent, fn ($query) => $query->where('id', '!=', session()->getId()))
            ->pluck('id');

        foreach ($sessionIds as $sessionId) {
            resolve('session')->getHandler()->destroy($sessionId);
        }

        $user->setRememberToken(Str::random(60));
        $user->save();
    }
}
