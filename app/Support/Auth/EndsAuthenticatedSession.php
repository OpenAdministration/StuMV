<?php

namespace App\Support\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Ends the current web session and tells every OIDC client the user holds a
 * live token for (and that registered a back_channel_logout_uri) that it
 * happened. Shared by App\Http\Controllers\Auth\AuthenticatedSessionController::destroy()
 * (the user's own "log out" action) and App\Http\Controllers\Oidc\EndSessionController
 * (an OIDC client redirecting the browser here per RP-Initiated Logout 1.0) -
 * both need the exact same session-teardown + notification behavior, just
 * triggered from different places.
 */
class EndsAuthenticatedSession
{
    public function end(): void
    {
        $user = Auth::user();
        if ($user instanceof User) {
            resolve(OidcLogoutNotifier::class)->notify($user);
        }

        Auth::guard('web')->logout();

        session()->invalidate();

        session()->regenerateToken();
    }
}
