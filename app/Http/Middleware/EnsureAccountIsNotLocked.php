<?php

namespace App\Http\Middleware;

use App\Ldap\Community;
use App\Ldap\Dn;
use App\Ldap\User as LdapUser;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountIsNotLocked
{
    /**
     * Discards the session of a user whose account was locked or whose LDAP
     * entry is gone after they logged in, e.g. via a "remember me" cookie.
     * Login itself is blocked separately by App\Ldap\Rules\DenyLockedUsers.
     * Also discards sessions from before the realm split (no realm on the user row).
     *
     * @param  Closure(Request):Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // pre-realm-split session: every login now stamps the realm
        if ($user !== null && $user->realm === null) {
            Auth::guard('web')->logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return to_route('login')->with('status', __('auth.session_outdated'));
        }

        $ldapUser = $user?->ldapOrNull();

        $gone = $user !== null && $ldapUser === null;
        if ($gone || ($ldapUser && LdapUser::isLockedByUsername($ldapUser->getFirstAttribute('uid'), Dn::parentOf($ldapUser)))) {
            $realmLoginUrl = Community::loginUrlFor($user->realm);

            Auth::guard('web')->logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect($realmLoginUrl);
        }

        return $next($request);
    }
}
