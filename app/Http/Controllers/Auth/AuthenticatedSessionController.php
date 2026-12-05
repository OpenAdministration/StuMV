<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\TwoFactorLoginRequest;
use App\Ldap\Community;
use App\Models\RealmBranding;
use App\Models\RealmIdentityProvider;
use App\Models\User;
use App\Providers\RouteServiceProvider;
use App\Support\EndsAuthenticatedSession;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the plain, realm-agnostic community picker (no username/lookup
     * involved - showing which realms exist is fine, showing which realm a
     * given username exists in would not be).
     *
     * @return Redirector|RedirectResponse|View
     */
    public function pickRealm(): Redirector|RedirectResponse|Factory|View
    {
        if (! Auth::guest()) {
            return redirect(RouteServiceProvider::home());
        }

        return view('auth.login-pick-realm', [
            'realms' => Community::query()->get(),
        ]);
    }

    /**
     * Redirect to the chosen realm's own login form. Deliberately does not
     * touch credentials or LDAP at all here.
     */
    public function selectRealm(Request $request): RedirectResponse
    {
        $request->validate(['realm' => ['required', 'string']]);

        return to_route('realm.login', ['realm' => $request->string('realm')]);
    }

    /**
     * Display the login view for a specific realm.
     *
     * @return Redirector|RedirectResponse|View
     */
    public function create(Community $realm): Redirector|RedirectResponse|Factory|View
    {
        if (! Auth::guest()) {
            return redirect(RouteServiceProvider::home());
        }

        return view('auth.login', [
            'realm' => $realm,
            'branding' => RealmBranding::forRealm($realm->getShortCode()),
            'identityProviders' => RealmIdentityProvider::where('realm', $realm->getShortCode())->where('enabled', true)->orderBy('name')->get(),
        ]);
    }

    /**
     * Handle an incoming authentication request, scoped to one realm.
     */
    public function store(Community $realm, LoginRequest $request): RedirectResponse
    {
        $request->ensureIsNotRateLimited();

        // The password can't be checked on its own for such an account (the
        // otp overlay only accepts password+code), so ask for the code first.
        if ($request->findLdapUser($realm)?->hasTotp()) {
            TwoFactorLoginRequest::stash($request);

            return to_route('realm.login.code', ['realm' => $realm->getShortCode()]);
        }

        $request->authenticate();

        return $this->completeLogin($realm, $request, ['pwd']);
    }

    public function createCode(Community $realm, Request $request): RedirectResponse|Factory|View
    {
        if (! TwoFactorLoginRequest::hasPending($request)) {
            return to_route('realm.login', ['realm' => $realm->getShortCode()]);
        }

        return view('auth.login-code', [
            'realm' => $realm,
            'branding' => RealmBranding::forRealm($realm->getShortCode()),
        ]);
    }

    public function storeCode(Community $realm, TwoFactorLoginRequest $request): RedirectResponse
    {
        if (! TwoFactorLoginRequest::hasPending($request)) {
            return to_route('realm.login', ['realm' => $realm->getShortCode()])
                ->withErrors(['uid' => __('auth.two_factor_expired')]);
        }

        try {
            $request->authenticate($request->code(), 'auth.two_factor_failed');
        } catch (ValidationException $validationException) {
            // A wrong password only shows up here, so start over from the password.
            $login = $request->login();
            TwoFactorLoginRequest::forget($request);

            return to_route('realm.login', ['realm' => $realm->getShortCode()])
                ->withInput(['uid' => $login])
                ->withErrors($validationException->errors());
        }

        TwoFactorLoginRequest::forget($request);

        return $this->completeLogin($realm, $request, ['pwd', 'otp']);
    }

    /** @param  list<string>  $methods  OIDC "amr" values */
    private function completeLogin(Community $realm, Request $request, array $methods): RedirectResponse
    {
        // Re-stamp this account's realm on every successful login, rather
        // than relying on it having been set correctly elsewhere (e.g. by
        // registration) - it's always trivially known here (the {realm}
        // route parameter the credentials were just validated against), so
        // this keeps App\Models\User.realm self-healing.
        User::current()->update(['realm' => $realm->getShortCode()]);

        $request->session()->regenerate();

        // The OIDC `auth_time` claim / `max_age` request parameter (see
        // App\Http\Middleware\EnforceMaxAge, App\Services\Oidc\CustomAuthCodeGrant)
        // need to know when this session's actual authentication happened -
        // Laravel's own session store has no such marker (only a
        // continuously-refreshed "last activity" timestamp), so every login
        // path stamps this explicitly.
        $request->session()->put('auth_time', time());
        $request->session()->put('auth_methods', $methods);

        return redirect()->intended(RouteServiceProvider::home());
    }

    /**
     * Destroy an authenticated session.
     *
     * @return RedirectResponse
     */
    public function destroy(Request $request, EndsAuthenticatedSession $endsSession, ?Community $realm = null): Redirector|RedirectResponse
    {
        $realmLoginUrl = $this->realmLoginUrl($realm, Auth::user());

        $endsSession->end();

        return redirect($request->input('redirect_uri', $realmLoginUrl));
    }

    public function confirmLogout(Request $request, ?Community $realm = null): Factory|View
    {
        $user = Auth::user();

        return view('auth.logout-confirm', [
            'realm' => $realm,
            'branding' => RealmBranding::forRealm($realm?->getShortCode() ?? $user?->realm),
            'redirect_uri' => $request->input('redirect_uri', $this->realmLoginUrl($realm, $user)),
            'shown_username' => "$user?->full_name ($user?->username)",
        ]);
    }

    /**
     * Where to send the user after logging out - the realm they were just
     * browsing (the {realm} this route was hit through, e.g. relevant for a
     * superadmin logging out of a different realm than their own), falling
     * back to their own account's realm for the rare realm-less logout route
     * (e.g. from /pick-realm). Falls back further still to the generic
     * picker if neither is known, or the realm no longer exists.
     */
    private function realmLoginUrl(?Community $realm, mixed $user): string
    {
        return Community::loginUrlFor($realm?->getShortCode() ?? $user?->realm);
    }
}
