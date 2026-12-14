<?php

namespace App\Http\Requests\Auth;

use App\Ldap\Community;
use App\Ldap\User as LdapUser;
use App\Models\User;
use App\Support\Accounts\RegistrationLock;
use App\Support\Auth\Totp;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LdapRecord\LdapRecordException;

class LoginRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'uid' => ['required', 'string'],
            'password' => ['required', 'string'],
            'code' => ['nullable', 'string', 'regex:/^\d{'.Totp::DIGITS.'}$/'],
        ];
    }

    public function login(): string
    {
        return (string) $this->input('uid');
    }

    public function password(): string
    {
        return (string) $this->input('password');
    }

    public function remember(): bool
    {
        return $this->boolean('remember');
    }

    /** Empty for accounts without a TOTP token. */
    public function code(): string
    {
        return (string) $this->input('code');
    }

    /**
     * Attempt to authenticate the request's credentials. For an account with
     * a TOTP token, OpenLDAP's otp overlay expects the code appended to the password.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        [$attribute, $value] = $this->loginAttribute();

        $credentials = [
            $attribute => $value,
            'password' => $this->password().$this->code(),
        ];

        try {
            $auth = Auth::attempt($credentials, $this->remember());
        } catch (LdapRecordException) {
            // this should not be needed, but it is for bad credentials right now -> TLS Error :/
            $auth = false;
        }
        if (! $auth) {
            RateLimiter::hit($this->throttleKey());

            if ($this->code() === '' && $this->resendVerificationIfUnconfirmed($attribute, $value)) {
                throw ValidationException::withMessages(['uid' => trans('auth.unverified')]);
            }

            throw ValidationException::withMessages([
                'uid' => trans($this->code() === '' ? 'auth.failed' : 'auth.two_factor_failed'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());
    }

    /**
     * Ensure the login request is not rate limited.
     *
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'uid' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        return Str::lower($this->login()).'|'.$this->ip();
    }

    // Locked until confirmed, so the bind fails; resend the link instead of a bare "unknown credentials"
    private function resendVerificationIfUnconfirmed(string $attribute, string $value): bool
    {
        $realm = $this->route('realm');
        if (! $realm instanceof Community) {
            return false;
        }

        $entry = LdapUser::query()->in($realm->peopleDn())->select(['*', 'pwdAccountLockedTime'])->where($attribute, '=', $value)->first();
        if (! RegistrationLock::isHeld($entry)) {
            return false;
        }

        $user = User::where('uid', $entry->getConvertedGuid())->first();
        if ($user === null || $user->hasVerifiedEmail()) {
            return false;
        }

        RateLimiter::attempt('verification-resend:'.$user->id, 1, function () use ($user): void {
            dispatch(fn () => $user->sendEmailVerificationNotification())->afterResponse();
        }, 600);

        return true;
    }

    /** @return array{0: 'mail'|'uid', 1: string} */
    private function loginAttribute(): array
    {
        $isEmail = Validator::make(['email' => $this->login()], ['email' => ['required', 'email']])->passes();

        return [$isEmail ? 'mail' : 'uid', $this->login()];
    }
}
