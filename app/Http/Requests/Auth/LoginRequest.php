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
    // Per name and address
    private const int MAX_ATTEMPTS = 5;

    // Per account across all IPs, so distributed guessing (also of TOTP codes) stalls; high enough that locking someone out is costly
    private const int ACCOUNT_MAX_ATTEMPTS = 10;

    private const int ACCOUNT_DECAY_SECONDS = 900;

    // Per address across all accounts, against spraying one password over many; generous for campus NAT
    private const int IP_MAX_ATTEMPTS = 50;

    private const int IP_DECAY_SECONDS = 900;

    private ?string $accountThrottleKey = null;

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
            'code' => ['nullable', 'string', 'regex:/^\d{'.Totp::DIGITS.'}\z/'],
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
            $auth = Auth::attempt($credentials);
        } catch (LdapRecordException) { // @phpstan-ignore catch.neverThrown (thrown through the Auth facade)
            // this should not be needed, but it is for bad credentials right now -> TLS Error :/
            $auth = false;
        }
        if (! $auth) {
            RateLimiter::hit($this->throttleKey());
            RateLimiter::hit($this->accountThrottleKey(), self::ACCOUNT_DECAY_SECONDS);
            RateLimiter::hit($this->ipThrottleKey(), self::IP_DECAY_SECONDS);

            // same answer either way, so it doesn't reveal which accounts await confirmation
            $this->resendVerificationIfUnconfirmed($attribute, $value);
            rescue(fn () => $this->recordFailure($attribute, $value), report: true);

            throw ValidationException::withMessages([
                'uid' => trans($this->code() === '' ? 'auth.failed' : 'auth.two_factor_failed'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());
        RateLimiter::clear($this->accountThrottleKey());
    }

    /**
     * Ensure the login request is not rate limited.
     *
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        $key = match (true) {
            RateLimiter::tooManyAttempts($this->throttleKey(), self::MAX_ATTEMPTS) => $this->throttleKey(),
            RateLimiter::tooManyAttempts($this->accountThrottleKey(), self::ACCOUNT_MAX_ATTEMPTS) => $this->accountThrottleKey(),
            RateLimiter::tooManyAttempts($this->ipThrottleKey(), self::IP_MAX_ATTEMPTS) => $this->ipThrottleKey(),
            default => null,
        };

        if ($key === null) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($key);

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

    /** Not cleared by a successful login, or logging into an own account would reset it */
    public function ipThrottleKey(): string
    {
        return 'login-ip:'.$this->ip();
    }

    /** Keyed by the account's own uid, so its username and email share one count. */
    public function accountThrottleKey(): string
    {
        if ($this->accountThrottleKey !== null) {
            return $this->accountThrottleKey;
        }

        [$attribute, $value] = $this->loginAttribute();
        $realm = $this->route('realm');
        $uid = $realm instanceof Community
            ? LdapUser::query()->in($realm->peopleDn())->where($attribute, '=', $value)->first()?->getFirstAttribute('uid')
            : null;

        return $this->accountThrottleKey = 'login-account:'.($realm instanceof Community ? $realm->getShortCode() : '')
            .'|'.Str::lower(is_string($uid) ? $uid : $this->login());
    }

    /** Only for existing accounts: a mistyped name may well be a password. */
    private function recordFailure(string $attribute, string $value): void
    {
        $realm = $this->route('realm');
        $entry = $realm instanceof Community
            ? LdapUser::query()->in($realm->peopleDn())->where($attribute, '=', $value)->first()
            : null;
        if ($entry === null) {
            return;
        }

        $entry->recordAction('login.failed', $realm->getShortCode(), ['two_factor_code' => $this->code() !== '']);
        // once, on the attempt that reaches a limit
        if (RateLimiter::attempts($this->throttleKey()) === self::MAX_ATTEMPTS
            || RateLimiter::attempts($this->accountThrottleKey()) === self::ACCOUNT_MAX_ATTEMPTS) {
            $entry->recordAction('login.locked_out', $realm->getShortCode());
        }
    }

    // Locked until confirmed, so the bind fails; the failure message mentions the resent link
    private function resendVerificationIfUnconfirmed(string $attribute, string $value): void
    {
        $realm = $this->route('realm');
        if (! $realm instanceof Community) {
            return;
        }

        $entry = LdapUser::query()->in($realm->peopleDn())->select(['*', 'pwdAccountLockedTime'])->where($attribute, '=', $value)->first();
        if (! RegistrationLock::isHeld($entry)) {
            return;
        }

        $user = User::where('uid', $entry->getConvertedGuid())->first();
        if ($user === null || $user->hasVerifiedEmail()) {
            return;
        }

        RateLimiter::attempt('verification-resend:'.$user->id, 1, function () use ($user): void {
            dispatch(fn () => $user->sendEmailVerificationNotification())->afterResponse();
        }, 600);
    }

    /** @return array{0: 'mail'|'uid', 1: string} */
    private function loginAttribute(): array
    {
        $isEmail = Validator::make(['email' => $this->login()], ['email' => ['required', 'email']])->passes();

        return [$isEmail ? 'mail' : 'uid', $this->login()];
    }
}
