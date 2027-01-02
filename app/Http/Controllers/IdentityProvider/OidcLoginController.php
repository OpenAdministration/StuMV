<?php

namespace App\Http\Controllers\IdentityProvider;

use App\Http\Controllers\Controller;
use App\Ldap\Community;
use App\Ldap\User as LdapUser;
use App\Models\IdentityProviderLink;
use App\Models\IdentityProviderSession;
use App\Models\RealmBranding;
use App\Models\RealmIdentityProvider;
use App\Models\User;
use App\Notifications\ConfirmIdentityProviderLink;
use App\Providers\RouteServiceProvider;
use App\Support\Auth\OidcProviderFactory;
use App\Support\Auth\Totp;
use App\Support\Auth\TwoFactorEnforcement;
use App\Support\Sync\IdentityProviderGroupRoleSync;
use App\Support\Sync\IdentityProviderGroupSync;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use InvalidArgumentException;
use SocialiteProviders\OpenIDConnect\Provider;

class OidcLoginController extends Controller
{
    private const string PENDING_LINK = 'identity_provider_link_pending';

    private const string PENDING_CREDENTIALS = 'identity_provider_link_credentials_pending';

    private const string CONFIRMED_LINK = 'identity_provider_link_confirmed';

    private const int LINK_LIFETIME_MINUTES = 30;

    public function __construct(private readonly OidcProviderFactory $providerFactory) {}

    /**
     * Send the visitor to the external identity provider's own login page.
     */
    public function redirect(Community $realm, RealmIdentityProvider $provider, Request $request): RedirectResponse
    {
        $this->authorizeProvider($realm, $provider);

        // Which of this realm's (possibly several) identity providers the
        // callback belongs to - orthogonal to Socialite's own `state` session
        // key, which only proves the redirect wasn't tampered with, not which
        // provider it was for.
        session(['identity_provider_id' => $provider->id]);

        try {
            return $this->buildProvider($realm, $provider, $request)->redirect();
        } catch (InvalidArgumentException $invalidArgumentException) {
            abort(400, $invalidArgumentException->getMessage());
        }
    }

    /**
     * Handle the identity provider's redirect back. A linked "sub" logs its
     * account in directly. Otherwise the email finds the account the link is
     * offered to by mail (see confirmLink()), or hands off to the "pick a
     * username" completion step for a brand-new account.
     *
     * Not restricted to guests (see routes/auth.php): group/role sync only
     * ever runs as a side effect of this method, so an already-authenticated
     * user has no way to pick up a mapping an admin added after their last
     * login short of this same flow - logging out first only to immediately
     * log back in as themselves. If someone else is already signed in,
     * though, this must never silently switch the session to a different
     * account, so that case is rejected instead.
     */
    public function callback(Community $realm, RealmIdentityProvider $provider, Request $request): RedirectResponse
    {
        $this->authorizeProvider($realm, $provider);

        $validProviderForSession = session('identity_provider_id') === $provider->id;
        session()->forget('identity_provider_id');

        abort_unless($validProviderForSession, 400, 'Invalid or expired SSO login attempt.');

        // Declining the consent screen is a deliberate user action, not a
        // fault - send them back to the login page instead of an error page.
        if ($request->query('error') === 'access_denied') {
            return to_route('realm.login', $realm)
                ->with('status', __('identity_providers.login_cancelled'));
        }

        try {
            $oidcUser = $this->buildProvider($realm, $provider, $request)->user();
        } catch (InvalidArgumentException $invalidArgumentException) {
            abort(400, $invalidArgumentException->getMessage());
        }

        // Trustworthy at this point: the id_token by signature, any merged-in
        // userinfo claims by the sub match the package itself already
        // enforces (OIDC Core 1.0 5.3.2) before returning them here.
        $claims = $oidcUser->getRaw();
        $email = $oidcUser->getEmail();

        abort_if(blank($email), 422, 'The identity provider did not return an email address.');
        $email = mb_strtolower($email);

        // An explicit "false" is refused outright; whatever the claim says,
        // StuMV verifies the address itself before it links or trusts it.
        // Providers that report every address as unverified are handled by
        // turning enforce_email_verified off for them.
        abort_if(
            $provider->enforce_email_verified
                && isset($claims['email_verified'])
                && ! filter_var($claims['email_verified'], FILTER_VALIDATE_BOOLEAN),
            422,
            'The identity provider reports this email address as unverified.'
        );

        $sub = (string) $oidcUser->getId();
        abort_if($sub === '', 422, 'The identity provider did not return a subject.');

        $linked = IdentityProviderLink::where('provider_id', $provider->id)->where('external_sub', $sub)->first()?->user;

        if ($linked instanceof User && $linked->realm === $realm->getShortCode()) {
            return $this->logIn($realm, $provider, $linked, $claims, $request);
        }

        $existing = User::where('email', $email)->where('realm', $realm->getShortCode())->first()
            ?? $this->userByAdditionalEmail($email, $realm);

        if ($existing) {
            abort_if(
                LdapUser::isLockedByUsername($existing->username, $realm->peopleDn()),
                403,
                'This account has been locked.'
            );

            // Whoever registered an unverified account chose its password, not necessarily the address owner
            abort_unless(
                $existing->hasVerifiedEmail(),
                409,
                'An account with this email address exists but has not been confirmed yet. Please confirm it via the link in the email first.'
            );

            if (! Auth::check()) {
                // a matching address alone is no proof: whoever runs the provider can assert any
                return $this->requestLinkConfirmation($realm, $provider, $existing, $email, $sub, $claims);
            }

            abort_unless(Auth::id() === $existing->id, 409, 'You are already signed in as a different account. Log out first to switch accounts via this identity provider.');
            $this->link($realm, $provider, $sub, $existing);

            return $this->logIn($realm, $provider, $existing, $claims, $request);
        }

        // Same reasoning as the abort_unless() above: an already-authenticated
        // visitor must never be steered toward creating/claiming a different
        // account through this flow. identity-provider.register is a guest
        // route anyway, so without this they'd just be silently bounced back
        // to their own dashboard by RedirectIfAuthenticated, losing the
        // pending registration state with no explanation.
        abort_if(Auth::check(), 409, 'You are already signed in as a different account. Log out first to register a new account via this identity provider.');

        session(['identity_provider_pending' => [
            'realm' => $realm->getShortCode(),
            'provider_id' => $provider->id,
            'email' => $email,
            'given_name' => $claims['given_name'] ?? '',
            'family_name' => $claims['family_name'] ?? '',
            'email_verified' => filter_var($claims['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'claims' => $claims,
        ]]);

        return to_route('identity-provider.register', $realm);
    }

    /**
     * Second half of linking an existing account: the link from the mail,
     * opened in the browser that started the login. Mailbox and session
     * together - an admin running the provider has neither of the target's.
     */
    public function confirmLink(Community $realm, RealmIdentityProvider $provider, string $token, Request $request): RedirectResponse
    {
        $this->authorizeProvider($realm, $provider);

        $tokenHash = hash('sha256', $token);

        // the same link loaded again, e.g. by a reload or a second click
        if (Auth::check() && $request->session()->get(self::CONFIRMED_LINK) === $tokenHash) {
            return redirect(RouteServiceProvider::home($realm->getShortCode()));
        }
        if (($request->session()->get(self::PENDING_CREDENTIALS)['token_hash'] ?? null) === $tokenHash) {
            return to_route('identity-provider.link.credentials', ['realm' => $realm, 'provider' => $provider->id]);
        }

        $pending = $request->session()->pull(self::PENDING_LINK);

        if (! is_array($pending)
            || $pending['realm'] !== $realm->getShortCode()
            || $pending['provider_id'] !== $provider->id
            || ! hash_equals($pending['token_hash'], $tokenHash)) {
            $this->rejectLink();
        }

        $user = User::where('id', $pending['user_id'])->where('realm', $realm->getShortCode())->firstOrFail();
        abort_if(Auth::check() && Auth::id() !== $user->id, 409, 'You are already signed in as a different account.');

        // The mailbox alone must not stand in for a second factor
        if (! Auth::check() && $user->ldapOrNull()?->hasTotp()) {
            $request->session()->put(self::PENDING_CREDENTIALS, $pending + ['expires_at' => now()->addMinutes(self::LINK_LIFETIME_MINUTES)->getTimestamp()]);

            return to_route('identity-provider.link.credentials', ['realm' => $realm, 'provider' => $provider->id]);
        }

        $this->link($realm, $provider, $pending['sub'], $user);
        $request->session()->put(self::CONFIRMED_LINK, $tokenHash);

        return $this->logIn($realm, $provider, $user, $pending['claims'], $request);
    }

    public function showLinkCredentials(Community $realm, RealmIdentityProvider $provider, Request $request): View
    {
        $this->pendingCredentials($realm, $provider, $request);

        return view('auth.confirm-identity-provider-link', [
            'realm' => $realm,
            'provider' => $provider,
            'branding' => RealmBranding::forRealm($realm->getShortCode()),
        ]);
    }

    public function confirmLinkCredentials(Community $realm, RealmIdentityProvider $provider, Request $request): RedirectResponse
    {
        $pending = $this->pendingCredentials($realm, $provider, $request);

        $request->validate([
            'password' => ['required', 'string'],
            'code' => ['required', 'string'],
        ]);

        $user = User::where('id', $pending['user_id'])->where('realm', $realm->getShortCode())->firstOrFail();
        $throttleKey = 'identity-provider-link:'.$user->id;

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            return back()->withErrors(['code' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($throttleKey)])]);
        }

        $code = (string) $request->input('code');
        if (! Totp::isWellFormed($code) || ! $user->ldap()->checkPassword($request->input('password').$code)) {
            RateLimiter::hit($throttleKey, 15 * 60);

            return back()->withErrors(['code' => __('auth.two_factor_failed')]);
        }

        RateLimiter::clear($throttleKey);
        $request->session()->forget(self::PENDING_CREDENTIALS);

        $this->link($realm, $provider, $pending['sub'], $user);
        $request->session()->put(self::CONFIRMED_LINK, $pending['token_hash']);

        return $this->logIn($realm, $provider, $user, $pending['claims'], $request);
    }

    /** The stock 403 page would not say why. */
    private function rejectLink(): never
    {
        abort(response()->view('errors.403', ['reason' => __('identity_providers.link_wrong_browser')], 403));
    }

    /** @return array{sub: string, user_id: int, claims: array<mixed>, token_hash: string} */
    private function pendingCredentials(Community $realm, RealmIdentityProvider $provider, Request $request): array
    {
        $this->authorizeProvider($realm, $provider);

        $pending = $request->session()->get(self::PENDING_CREDENTIALS);

        if (! is_array($pending)
            || $pending['realm'] !== $realm->getShortCode()
            || $pending['provider_id'] !== $provider->id
            || ! is_int($pending['expires_at'] ?? null) || $pending['expires_at'] < time()
            || ! is_string($pending['sub'] ?? null)
            || ! is_int($pending['user_id'] ?? null)
            || ! is_array($pending['claims'] ?? null)
            || ! is_string($pending['token_hash'] ?? null)) {
            $this->rejectLink();
        }

        return ['sub' => $pending['sub'], 'user_id' => $pending['user_id'], 'claims' => $pending['claims'], 'token_hash' => $pending['token_hash']];
    }

    /** @param  array<string, mixed>  $claims */
    private function logIn(Community $realm, RealmIdentityProvider $provider, User $user, array $claims, Request $request): RedirectResponse
    {
        abort_if(LdapUser::isLockedByUsername($user->username, $realm->peopleDn()), 403, 'This account has been locked.');

        if (Auth::check()) {
            abort_unless(Auth::id() === $user->id, 409, 'You are already signed in as a different account. Log out first to switch accounts via this identity provider.');
        } else {
            Auth::login($user);
            $request->session()->regenerate();
            $request->session()->put('auth_time', time());
            TwoFactorEnforcement::markIdentityProviderLogin($request->session());
        }

        resolve(IdentityProviderGroupRoleSync::class)->apply($provider, $user->username, $claims);
        resolve(IdentityProviderGroupSync::class)->apply($provider, $user->username, $claims);
        $this->rememberSession($provider, $claims, $request->session()->getId());

        return redirect()->intended(RouteServiceProvider::home($realm->getShortCode()));
    }

    /** @param  array<string, mixed>  $claims */
    private function requestLinkConfirmation(Community $realm, RealmIdentityProvider $provider, User $user, string $email, string $sub, array $claims): RedirectResponse
    {
        $token = Str::random(40);

        session([self::PENDING_LINK => [
            'realm' => $realm->getShortCode(),
            'provider_id' => $provider->id,
            'sub' => $sub,
            'user_id' => $user->id,
            'claims' => $claims,
            'token_hash' => hash('sha256', $token),
        ]]);

        $url = URL::temporarySignedRoute('identity-provider.link', now()->addMinutes(self::LINK_LIFETIME_MINUTES), [
            'realm' => $realm, 'provider' => $provider->id, 'token' => $token,
        ]);
        $notification = new ConfirmIdentityProviderLink($url, $provider->name, (string) $realm->getLongName());

        // Deferred - QUEUE_CONNECTION is "sync" with no worker.
        dispatch(fn () => Notification::route('mail', $email)->notify($notification))->afterResponse();

        return to_route('realm.login', $realm)->with('status', __('identity_providers.link_mail_sent', ['email' => $email]));
    }

    private function link(Community $realm, RealmIdentityProvider $provider, string $sub, User $user): void
    {
        $link = IdentityProviderLink::firstOrCreate(
            ['provider_id' => $provider->id, 'external_sub' => $sub],
            ['user_id' => $user->id]
        );
        abort_unless($link->user_id === $user->id, 409, 'This external account is already linked to another account.');

        if ($link->wasRecentlyCreated) {
            $user->ldapOrNull()?->recordAction('member.identity_provider_linked', $realm->getShortCode(), ['identity_provider' => $provider->name], $user);
        }
    }

    /**
     * OpenID Connect Back-Channel Logout 1.0: the external identity provider
     * calls this directly (server-to-server, no browser/session/CSRF token
     * involved) when the user logs out there, so the matching StuMV
     * session(s) - found via the IdentityProviderSession rows written by
     * rememberSession() - can be ended too. Errors are returned as a JSON
     * body per the spec (section 2.6) rather than Laravel's usual abort()
     * pages, since the caller is a machine, not a browser.
     */
    public function backChannelLogout(Community $realm, RealmIdentityProvider $provider, Request $request): JsonResponse
    {
        if (! $provider->enabled || $provider->realm !== $realm->getShortCode()) {
            return $this->backChannelLogoutError('invalid_request', 'Unknown identity provider.');
        }

        $logoutToken = (string) $request->input('logout_token', '');

        if ($logoutToken === '') {
            return $this->backChannelLogoutError('invalid_request', 'Missing logout_token.');
        }

        try {
            $claims = $this->buildProvider($realm, $provider, $request)->verifyLogoutToken($logoutToken);
        } catch (InvalidArgumentException $invalidArgumentException) {
            return $this->backChannelLogoutError('invalid_request', $invalidArgumentException->getMessage());
        }

        $sessions = $this->sessionsToTerminate($provider, $claims);

        foreach ($sessions as $session) {
            resolve('session')->getHandler()->destroy($session->session_id);
        }

        IdentityProviderSession::whereKey($sessions->modelKeys())->delete();

        return response()->json([], 200)->header('Cache-Control', 'no-store');
    }

    /**
     * Back-Channel Logout 1.0 2.4 lets a logout_token identify what ended by
     * "sid", by "sub", or by both. sid is the precise one - it names the one
     * session that ended, where sub would also take down this user's other
     * sessions, which may well still be valid at the provider. So sid wins
     * wherever it's present, with sub left to cover only those sessions
     * recorded before the provider started sending one (external_sid null).
     *
     * @param  array<string, mixed>  $claims
     * @return Collection<int, IdentityProviderSession>
     */
    private function sessionsToTerminate(RealmIdentityProvider $provider, array $claims): Collection
    {
        if (! isset($claims['sid'])) {
            return IdentityProviderSession::where('provider_id', $provider->id)
                ->where('external_sub', $claims['sub'])
                ->get();
        }

        return IdentityProviderSession::where('provider_id', $provider->id)
            ->where(function ($query) use ($claims): void {
                $query->where('external_sid', $claims['sid']);

                if (isset($claims['sub'])) {
                    $query->orWhere(fn ($subQuery) => $subQuery
                        ->where('external_sub', $claims['sub'])
                        ->whereNull('external_sid'));
                }
            })
            ->get();
    }

    private function backChannelLogoutError(string $error, string $description): JsonResponse
    {
        return response()->json(['error' => $error, 'error_description' => $description], 400)
            ->header('Cache-Control', 'no-store');
    }

    /**
     * Looks the account up by one of its additional email addresses, for when
     * the provider asserts an address that isn't anyone's primary. Those are
     * further values of the same LDAP "mail" attribute (see App\Ldap\User),
     * so one query covers them - the primary is only reached here if the
     * database lookup above already missed it, which means the account has no
     * database row yet.
     *
     * That case is rejected rather than falling through to the "create a new
     * account" path: the address demonstrably belongs to an existing LDAP
     * entry, and registering a second account for it would leave two entries
     * claiming the same address. It resolves itself as soon as the account
     * has signed in once with its password, which is what creates the row.
     */
    private function userByAdditionalEmail(string $email, Community $realm): ?User
    {
        $ldapUser = LdapUser::query()->in($realm->peopleDn())->where('mail', '=', $email)->first();

        if ($ldapUser === null) {
            return null;
        }

        $existing = User::where('uid', $ldapUser->getConvertedGuid())->first();

        abort_if($existing === null, 409, 'This email address belongs to an account that has not signed in yet. Please sign in with your password once first.');

        return $existing;
    }

    /**
     * Records which StuMV session a login via this provider/sub established,
     * so a later logout_token for that sub can find and end it. Skipped
     * silently if the provider didn't return a sub - back-channel logout
     * simply won't be able to reach that session, everything else about the
     * login still works. Keyed on session_id (unique in the schema) via
     * updateOrCreate rather than create(), since an already-authenticated
     * user re-running this flow to pick up a new mapping (see callback()'s
     * doc comment) keeps their existing session_id - a plain create() would
     * hit that unique constraint on every such re-sync.
     *
     * @param  array<string, mixed>  $claims
     */
    private function rememberSession(RealmIdentityProvider $provider, array $claims, string $sessionId): void
    {
        if (empty($claims['sub'])) {
            return;
        }

        IdentityProviderSession::updateOrCreate(
            ['session_id' => $sessionId],
            [
                'provider_id' => $provider->id,
                'external_sub' => $claims['sub'],
                // Only some providers issue one; it lets a later logout_token
                // end exactly this session rather than all of the user's.
                'external_sid' => $claims['sid'] ?? null,
            ]
        );
    }

    private function authorizeProvider(Community $realm, RealmIdentityProvider $provider): void
    {
        abort_unless($provider->enabled && $provider->realm === $realm->getShortCode(), 404);
    }

    private function buildProvider(Community $realm, RealmIdentityProvider $provider, Request $request): Provider
    {
        return $this->providerFactory->make($request, [
            'client_id' => $provider->client_id,
            'client_secret' => $provider->client_secret,
            'redirect' => route('identity-provider.callback', ['realm' => $realm, 'provider' => $provider->id]),
            'base_url' => rtrim($provider->issuer, '/'),
            'scopes' => $provider->scopes,
            'require_email' => true,
        ]);
    }
}
