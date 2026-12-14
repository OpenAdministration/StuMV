<?php

namespace App\Livewire\Concerns;

use App\Ldap\Community;
use App\Ldap\User;
use App\Models\User as EloquentUser;
use App\Notifications\TwoFactorChanged;
use App\Support\Auth\Totp;
use App\Support\Auth\TwoFactorEnforcement;
use Flux\Flux;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/** Shared by the profile's account page and the setup page enforcement sends people to. */
trait EnrollsTwoFactor
{
    public string $password = '';

    public string $code = '';

    public int $enrollmentStep = 1;

    public function confirmEnrollment(): void
    {
        $this->ensureIsSelf();
        $secret = $this->pendingSecret();
        abort_if($secret === null, 409);

        $this->validate([
            'password' => ['required', 'string'],
            'code' => ['required', 'string'],
        ]);

        if ($this->isThrottled('code')) {
            return;
        }

        if (! Totp::verify($secret, $this->code)) {
            $this->failAttempt('code', __('profile.two_factor.invalid_code'));

            return;
        }

        $ldapUser = $this->findLdapUser();

        if (! $ldapUser->checkPassword($this->password)) {
            $this->failAttempt('password', __('auth.password'));

            return;
        }

        RateLimiter::clear($this->throttleKey());
        $ldapUser->enableTotp($secret);
        $ldapUser->recordAction('profile.two_factor_enabled', $this->realm_uid);
        $this->notifyPerson($ldapUser, 'enabled');

        session()->forget($this->pendingSecretKey());
        TwoFactorEnforcement::markEnrolled(session()->driver());
        $this->destroySessions(exceptCurrent: true);
        $this->reset('password', 'code');

        Flux::toast(variant: 'success', text: __('profile.two_factor.enabled'));

        $this->redirectIntended($this->afterEnrollmentUrl());
    }

    abstract protected function afterEnrollmentUrl(): string;

    /** Password and code checks, for setting up and disabling alike. */
    protected function isThrottled(string $field): bool
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return false;
        }

        $this->addError($field, __('profile.two_factor.throttle', ['seconds' => RateLimiter::availableIn($this->throttleKey())]));

        return true;
    }

    protected function failAttempt(string $field, string $message): void
    {
        RateLimiter::hit($this->throttleKey());
        $this->addError($field, $message);
    }

    protected function throttleKey(): string
    {
        return 'two-factor:'.$this->realm_uid.'|'.$this->currentUsername;
    }

    protected function createPendingSecret(): void
    {
        session()->put($this->pendingSecretKey(), Crypt::encryptString(Totp::generateSecret()));
    }

    /** @return array{secret: ?string, qrCode: ?string} */
    protected function enrollmentViewData(): array
    {
        $secret = $this->isSelf() ? $this->pendingSecret() : null;

        if ($secret === null) {
            return ['secret' => null, 'qrCode' => null];
        }

        $community = Community::findOrFailByUid($this->realm_uid);
        $uri = Totp::provisioningUri($secret, $community->description[0] ?? $this->realm_uid, $this->currentUsername);

        return [
            'secret' => trim(chunk_split(Totp::base32($secret), 4, ' ')),
            'qrCode' => Totp::qrCodeSvg($uri),
        ];
    }

    protected function isSelf(): bool
    {
        $user = auth()->user();

        return $user instanceof EloquentUser
            && $user->username === $this->currentUsername
            && $user->realm === $this->realm_uid;
    }

    protected function ensureIsSelf(): void
    {
        abort_unless($this->isSelf(), 403);
    }

    protected function findLdapUser(): User
    {
        return User::query()
            ->in(Community::findOrFailByUid($this->realm_uid)->peopleDn())
            ->where('uid', '=', $this->currentUsername)
            ->first() ?? abort(404);
    }

    protected function pendingSecretKey(): string
    {
        return 'two_factor_pending_secret.'.$this->realm_uid.'.'.$this->currentUsername;
    }

    protected function pendingSecret(): ?string
    {
        $encrypted = session($this->pendingSecretKey());

        return is_string($encrypted) ? Crypt::decryptString($encrypted) : null;
    }

    /** @param  'enabled'|'disabled'|'reset'  $change */
    protected function notifyPerson(User $ldapUser, string $change): void
    {
        $email = $ldapUser->getFirstAttribute('mail');

        if (! is_string($email) || $email === '') {
            return;
        }

        $notification = new TwoFactorChanged(
            $change,
            (string) $ldapUser->getFirstAttribute('givenName'),
            Community::findOrFailByUid($this->realm_uid)->getLongName(),
            route('profile.account', ['realm' => $this->realm_uid, 'username' => $this->currentUsername]),
        );

        // Deferred - QUEUE_CONNECTION is "sync" with no worker.
        dispatch(fn () => Notification::route('mail', $email)->notify($notification))->afterResponse();
    }

    protected function destroySessions(bool $exceptCurrent): void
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
