<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Passport\Exceptions\AuthenticationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * OIDC Core 1.0 §3.1.2.1: `max_age` asks the OP to force re-authentication
 * if the end-user's last authentication is older than the given number of
 * seconds. Mirrors exactly how Passport's own AuthorizationController
 * handles `prompt=login` (logout + invalidate the session + regenerate the
 * CSRF token, then throw its own AuthenticationException) - this app's
 * AuthenticationException::redirectUsing() customization
 * (App\Providers\AppServiceProvider::boot()) already sends that exception to
 * this realm's own login page, and Laravel's default redirect()->guest()
 * call stores the current full URL - this /authorize request, max_age and
 * all - as the post-login "intended" redirect
 * (App\Http\Controllers\Auth\AuthenticatedSessionController::store() already
 * honours that via redirect()->intended()), so the user lands right back
 * here with a fresh session('auth_time') once they've re-authenticated.
 */
class EnforceMaxAge
{
    /**
     * @param  Closure(Request):Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (self::requiresLogin($request)) {
            Auth::guard()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            // a login after this moment satisfies max_age for this very request, however the seconds fall
            $request->session()->put(self::REAUTH_REQUESTED_AT, ['at' => time(), 'request' => self::fingerprint($request)]);

            throw new AuthenticationException;
        }

        // the first authorize request after the login uses up the marker, whether it was the one it was for or not
        if (Auth::check()) {
            $request->session()->forget(self::REAUTH_REQUESTED_AT);
        }

        return $next($request);
    }

    private const string REAUTH_REQUESTED_AT = 'oidc_reauth_requested_at';

    /** Core §3.1.2.1: the last login is older than max_age allows. */
    public static function requiresLogin(Request $request): bool
    {
        $maxAge = $request->query('max_age');

        if (! is_numeric($maxAge) || ! Auth::check()) {
            return false;
        }

        $authTime = $request->session()->get('auth_time');
        if ($authTime === null) {
            return true;
        }

        if (self::satisfiesRequestedReauth($request)) {
            return false;
        }

        return time() - (int) $authTime > (int) $maxAge;
    }

    private static function satisfiesRequestedReauth(Request $request): bool
    {
        $requested = $request->session()->get(self::REAUTH_REQUESTED_AT);
        $authTime = $request->session()->get('auth_time');

        return Auth::check()
            && is_array($requested) && is_int($requested['at'] ?? null) && is_string($requested['request'] ?? null)
            && hash_equals($requested['request'], self::fingerprint($request))
            && is_numeric($authTime) && (int) $authTime >= $requested['at'];
    }

    private static function fingerprint(Request $request): string
    {
        return hash('sha256', $request->fullUrl());
    }
}
