<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Auth\TwoFactorEnforcement;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTwoFactorEnrolled
{
    /** Routes that stay reachable while the setup is still outstanding. */
    private const array EXEMPT_ROUTES = [
        'two-factor.setup',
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
            || $request->routeIs(...self::EXEMPT_ROUTES)
            // checked against the snapshot's page route as persistent middleware instead
            || $request->routeIs('*livewire.update')
            || ! TwoFactorEnforcement::requiresEnrollment($user, $request->session())) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            abort(403, 'Two-factor authentication must be set up first.');
        }

        // Also catches the OIDC authorize endpoint, which resumes afterwards.
        return redirect()->guest(route('two-factor.setup', ['realm' => $user->realm]));
    }
}
