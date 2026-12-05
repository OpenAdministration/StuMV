<?php

namespace App\Http\Requests\Auth;

use App\Ldap\Community;
use App\Ldap\User as LdapUser;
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

    /** Looked up by the service account, so the password is not checked here. */
    public function findLdapUser(Community $realm): ?LdapUser
    {
        [$attribute, $value] = $this->loginAttribute();

        return LdapUser::query()->in($realm->peopleDn())->where($attribute, '=', $value)->first();
    }

    /**
     * Attempt to authenticate the request's credentials. For an account with
     * a TOTP token, OpenLDAP's otp overlay expects $code appended to the password.
     *
     * @throws ValidationException
     */
    public function authenticate(string $code = '', string $failedMessage = 'auth.failed'): void
    {
        $this->ensureIsNotRateLimited();

        [$attribute, $value] = $this->loginAttribute();

        $credentials = [
            $attribute => $value,
            'password' => $this->password().$code,
        ];

        try {
            $auth = Auth::attempt($credentials, $this->remember());
        } catch (LdapRecordException) {
            // this should not be needed, but it is for bad credentials right now -> TLS Error :/
            $auth = false;
        }
        if (! $auth) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'uid' => trans($failedMessage),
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

    /** @return array{0: 'mail'|'uid', 1: string} */
    private function loginAttribute(): array
    {
        $isEmail = Validator::make(['email' => $this->login()], ['email' => ['required', 'email']])->passes();

        return [$isEmail ? 'mail' : 'uid', $this->login()];
    }
}
