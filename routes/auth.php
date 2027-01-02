<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\VerifyAdditionalEmailController;
use App\Http\Controllers\Auth\VerifyEmailController;
use App\Http\Controllers\IdentityProvider\OidcLoginController;
use App\Livewire\AcceptInvitation;
use App\Livewire\Auth\AcceptTerms;
use App\Livewire\Auth\CompleteIdentityProviderRegistration;
use App\Livewire\Auth\SetUpTwoFactor;
use App\Livewire\Profile\Sessions;
use App\Livewire\RegisterUser;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    // Plain, realm-agnostic community picker - deliberately does no
    // username-based lookup (that would leak which realms a given username
    // exists in before the visitor has authenticated at all).
    Route::get('login', [AuthenticatedSessionController::class, 'pickRealm'])->name('login');
    Route::post('login', [AuthenticatedSessionController::class, 'selectRealm']);

    Route::get('{realm}/login', [AuthenticatedSessionController::class, 'create'])->name('realm.login');
    Route::post('{realm}/login', [AuthenticatedSessionController::class, 'store']);

    // No separate register picker - registration is into one specific realm
    // (resolved by the domain the visitor's email belongs to, see
    // DomainRegistrationRule), so the realm still has to be chosen up front,
    // but that's now the same picker used for login (the realm-specific
    // login page it lands on links onward to {realm}/register). The admin
    // realm is never offered there and denyAdminRealm blocks it outright if
    // {realm}/register is visited directly.
    Route::get('register', fn () => to_route('login'))->name('register');

    Route::livewire('{realm}/register', RegisterUser::class)->name('realm.register')
        ->middleware('denyAdminRealm');

    // The signed link a realm admin/moderator sends via App\Livewire\Tools\InviteUser
    // - realm, invitation, and hash are all part of the signature, so a
    // tampered id/realm combination or an expired link never reaches
    // AcceptInvitation::mount() at all (see the "signed" middleware).
    Route::livewire('{realm}/invitation/{invitation}/{hash}', AcceptInvitation::class)->name('invitation.accept')
        ->middleware(['signed', 'throttle:6,1', 'denyAdminRealm']);

    // Realm-scoped like login/register: LDAP auth queries always go through
    // ScopedToRealmPeople, which resolves the realm from this {realm} route
    // parameter first - without it, the guard has nothing to scope the
    // lookup to and aborts.
    Route::get('{realm}/forgot-password', [PasswordResetLinkController::class, 'create'])
        ->name('password.request');

    Route::post('{realm}/forgot-password', [PasswordResetLinkController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('password.email');

    Route::get('{realm}/reset-password/{token}', [NewPasswordController::class, 'create'])
        ->name('password.reset');

    Route::post('{realm}/reset-password', [NewPasswordController::class, 'store'])
        ->name('password.update');

    // External OIDC ("Login with X")
    Route::livewire('{realm}/identity-provider/register', CompleteIdentityProviderRegistration::class)->name('identity-provider.register');
});

Route::get('{realm}/identity-provider/{provider}', [OidcLoginController::class, 'redirect'])->name('identity-provider.redirect');
Route::get('{realm}/identity-provider/{provider}/callback', [OidcLoginController::class, 'callback'])->name('identity-provider.callback');
Route::get('{realm}/identity-provider/{provider}/link/{token}', [OidcLoginController::class, 'confirmLink'])
    ->middleware(['signed', 'throttle:6,1'])
    ->name('identity-provider.link');
Route::get('{realm}/identity-provider/{provider}/confirm-link', [OidcLoginController::class, 'showLinkCredentials'])
    ->middleware('guest')
    ->name('identity-provider.link.credentials');
Route::post('{realm}/identity-provider/{provider}/confirm-link', [OidcLoginController::class, 'confirmLinkCredentials'])
    ->middleware(['guest', 'throttle:6,1']);

// OpenID Connect Back-Channel Logout 1.0
Route::post('{realm}/identity-provider/{provider}/backchannel-logout', [OidcLoginController::class, 'backChannelLogout'])
    ->name('identity-provider.backchannel-logout');

Route::middleware('auth')->group(function (): void {
    Route::get('{realm}/verify-email', [EmailVerificationPromptController::class, '__invoke'])
        ->name('verification.notice');

    Route::post('{realm}/email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('verification.send');

    Route::livewire('{realm}/profile/{username}/sessions', Sessions::class)->name('profile.sessions');
    Route::livewire('{realm}/two-factor/setup', SetUpTwoFactor::class)->name('two-factor.setup');
    Route::livewire('{realm}/terms/accept', AcceptTerms::class)->name('terms.accept');

    // Realm-scoped like login - lets logout redirect back to the same
    // realm's own login page rather than the one on the account's own
    // record, which matters e.g. for a superadmin logging out of a
    // different realm than their own. Still coupled with the plain,
    // realm-agnostic routes below for the rare page with no {realm} segment
    // at all (e.g. /pick-realm).
    Route::post('{realm}/logout', [AuthenticatedSessionController::class, 'destroy'])->name('realm.logout');
    Route::get('{realm}/logout', [AuthenticatedSessionController::class, 'confirmLogout'])->name('realm.logout.confirm');

    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
    Route::get('logout', [AuthenticatedSessionController::class, 'confirmLogout'])->name('logout.confirm');
});

// Outside the "auth" group for the same reason as the additional-address link below.
Route::get('{realm}/verify-email/{id}/{hash}', [VerifyEmailController::class, '__invoke'])
    ->middleware(['signed', 'throttle:6,1'])
    ->name('verification.verify');

// Deliberately in neither the "guest" nor the "auth" group: the link is sent
// to the address being confirmed and reading that mailbox is the whole proof,
// so it has to work both for someone already signed in and for someone
// opening it on a device they aren't signed in on. The signature and the
// address hash are what protect it.
Route::get('{realm}/profile/emails/{additionalEmail}/verify/{hash}', VerifyAdditionalEmailController::class)
    ->middleware(['signed', 'throttle:6,1'])
    ->name('profile.emails.verify');
