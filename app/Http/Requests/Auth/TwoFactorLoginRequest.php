<?php

namespace App\Http\Requests\Auth;

use App\Support\Auth\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

/**
 * Second login step: the code plus the credentials stashed by the first one
 * (see self::stash()), sent to LDAP together in a single bind.
 */
class TwoFactorLoginRequest extends LoginRequest
{
    private const string SESSION_KEY = 'login.pending_two_factor';

    private const int TTL_SECONDS = 300;

    public static function stash(LoginRequest $request): void
    {
        $request->session()->put(self::SESSION_KEY, [
            'uid' => $request->login(),
            'password' => Crypt::encryptString($request->password()),
            'remember' => $request->remember(),
            'expires_at' => time() + self::TTL_SECONDS,
        ]);
    }

    public static function hasPending(Request $request): bool
    {
        return self::pendingFrom($request) !== null;
    }

    public static function forget(Request $request): void
    {
        $request->session()->forget(self::SESSION_KEY);
    }

    /** @return array<string, mixed> */
    #[\Override]
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'regex:/^\d{'.Totp::DIGITS.'}$/'],
        ];
    }

    public function code(): string
    {
        return (string) $this->input('code');
    }

    #[\Override]
    public function login(): string
    {
        return (string) (self::pendingFrom($this)['uid'] ?? '');
    }

    #[\Override]
    public function password(): string
    {
        $encrypted = self::pendingFrom($this)['password'] ?? null;

        return is_string($encrypted) ? Crypt::decryptString($encrypted) : '';
    }

    #[\Override]
    public function remember(): bool
    {
        return (bool) (self::pendingFrom($this)['remember'] ?? false);
    }

    /** @return array<string, mixed>|null */
    private static function pendingFrom(Request $request): ?array
    {
        $pending = $request->session()->get(self::SESSION_KEY);

        if (! is_array($pending) || ($pending['expires_at'] ?? 0) < time()) {
            return null;
        }

        return $pending;
    }
}
