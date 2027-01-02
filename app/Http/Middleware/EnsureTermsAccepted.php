<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\TermsOfUse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTermsAccepted
{
    /** Routes that stay reachable until the terms are accepted; the 2FA setup comes after. */
    private const array EXEMPT_ROUTES = [
        'terms.accept',
        'realm.terms',
        'logout',
        'logout.confirm',
        'realm.logout',
        'realm.logout.confirm',
    ];

    /** @param  Closure(Request):Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User
            || $user->realm === null
            || $request->routeIs(...self::EXEMPT_ROUTES)
            // checked against the snapshot's page route as persistent middleware instead
            || $request->routeIs('*livewire.update')
            || ! TermsOfUse::requiresAcceptance($user->realm, $user->username, $request->session())) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            abort(403, 'The terms of use must be accepted first.');
        }

        return redirect()->guest(route('terms.accept', ['realm' => $user->realm]));
    }
}
