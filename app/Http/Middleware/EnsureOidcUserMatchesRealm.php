<?php

namespace App\Http\Middleware;

use App\Ldap\Community;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Laravel\Passport\Exceptions\AuthenticationException;
use Symfony\Component\HttpFoundation\Response;

/** A realm's clients only get its own, verified accounts; others sign in again here, as with prompt=login. */
class EnsureOidcUserMatchesRealm
{
    /**
     * @param  Closure(Request):Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $realm = $request->route('realm');
        abort_unless($realm instanceof Community, 404);

        $user = Auth::user();
        if (! $user instanceof User) {
            return $next($request);
        }

        if ($user->realm === $realm->getShortCode()) {
            return $user->hasVerifiedEmail()
                ? $next($request)
                : Redirect::guest(route('verification.notice', ['realm' => $realm->getShortCode()]));
        }

        Auth::guard()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        throw new AuthenticationException;
    }
}
