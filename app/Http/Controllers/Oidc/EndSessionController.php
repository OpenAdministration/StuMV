<?php

namespace App\Http\Controllers\Oidc;

use App\Http\Controllers\Controller;
use App\Ldap\Community;
use App\Models\PassportClient;
use App\Models\RealmBranding;
use App\Services\Oidc\SigningKeyFile;
use App\Support\Auth\EndsAuthenticatedSession;
use App\Support\Auth\PostLogoutRedirectPattern;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Lcobucci\JWT\Configuration;
use Lcobucci\JWT\Signer\Rsa\Sha256;
use Lcobucci\JWT\UnencryptedToken;
use Lcobucci\JWT\Validation\Constraint\SignedWith;
use Throwable;

/**
 * OpenID Connect RP-Initiated Logout 1.0: a client redirects the user's
 * browser here (optionally carrying id_token_hint/client_id/
 * post_logout_redirect_uri/state) to end their StuMV session, then get
 * redirected back. Advertised as end_session_endpoint by
 * RealmDiscoveryController. Deliberately outside the "auth" middleware
 * group (like jwks/discovery) - per spec, this must also work for a
 * visitor whose local session has already expired or never existed.
 * Without an id_token_hint naming the signed-in user, the user confirms
 * first, so a mere link or <img> cannot log anyone out.
 */
class EndSessionController extends Controller
{
    public function __invoke(Request $request, Community $realm, EndsAuthenticatedSession $endsSession): RedirectResponse|View
    {
        $hint = $this->idTokenHint($request);
        $client = $this->resolveClient($request, $realm, $hint);
        $postLogoutRedirectUri = $this->validatedRedirectUri($request, $client);

        if (! Auth::guest()) {
            // spec §2: without a hint naming this session's user, the user must be asked
            if (! $this->hintNamesCurrentUser($hint, $client) && ! $this->confirmedByUser($request)) {
                return $this->confirmation($request, $realm, $client, $postLogoutRedirectUri);
            }

            $endsSession->end();
        }

        if ($postLogoutRedirectUri === null) {
            return redirect(Community::loginUrlFor($realm->getShortCode()));
        }

        return redirect($this->withState($postLogoutRedirectUri, $request));
    }

    /**
     * id_token_hint is preferred over the bare client_id param (spoofable by
     * anyone, since it's just a query string). If both are given they must
     * name the same client (spec §2), otherwise neither is trusted.
     *
     * @param  array{aud: string, sub: ?string}|null  $hint
     */
    private function resolveClient(Request $request, Community $realm, ?array $hint): ?PassportClient
    {
        $clientIdParam = $request->string('client_id')->toString() ?: null;

        if ($hint !== null && $clientIdParam !== null && $clientIdParam !== $hint['aud']) {
            return null;
        }

        $clientId = $hint['aud'] ?? $clientIdParam;

        if ($clientId === null) {
            return null;
        }

        return PassportClient::where('community_uid', $realm->getShortCode())->find($clientId);
    }

    /** @param  array{aud: string, sub: ?string}|null  $hint */
    private function hintNamesCurrentUser(?array $hint, ?PassportClient $client): bool
    {
        // sub is the LDAP entryUUID, see App\Entities\IdentityEntity
        $uid = Auth::user()?->uid;

        return $hint !== null && $client instanceof PassportClient && is_string($uid) && $uid !== '' && $hint['sub'] === $uid;
    }

    /** The confirmation form posts back here; the route is CSRF-exempt for clients' own logout forms. */
    private function confirmedByUser(Request $request): bool
    {
        $token = $request->input('_token');

        return $request->isMethod('post')
            && $request->boolean('logout_confirmed')
            && is_string($token)
            && hash_equals((string) $request->session()->token(), $token);
    }

    private function confirmation(Request $request, Community $realm, ?PassportClient $client, ?string $postLogoutRedirectUri): View
    {
        $user = Auth::user();

        return view('auth.logout-confirm', [
            'realm' => $realm,
            'branding' => RealmBranding::forRealm($realm->getShortCode()),
            'action' => route('realm.openid.end_session', ['realm' => $realm]),
            'fields' => array_filter([
                'logout_confirmed' => '1',
                'client_id' => $postLogoutRedirectUri !== null ? $client?->id : null,
                'post_logout_redirect_uri' => $postLogoutRedirectUri,
                'state' => $postLogoutRedirectUri !== null ? $request->string('state')->toString() : null,
            ], fn (?string $value): bool => $value !== null && $value !== ''),
            'shown_username' => "$user?->full_name ($user?->username)",
        ]);
    }

    /**
     * Verifies only the id_token_hint's signature, not its expiry - per
     * spec (§2), a client may hint with an already-expired ID Token, and
     * the OP is expected to still honor it for this purpose.
     *
     * @return array{aud: string, sub: ?string}|null
     */
    private function idTokenHint(Request $request): ?array
    {
        $hint = $request->string('id_token_hint')->toString();

        if (! $hint) {
            return null;
        }

        try {
            $config = Configuration::forAsymmetricSigner(
                new Sha256,
                SigningKeyFile::private(),
                SigningKeyFile::public(),
            );

            $token = $config->parser()->parse($hint);

            if (! $token instanceof UnencryptedToken || ! $config->validator()->validate($token, new SignedWith($config->signer(), $config->verificationKey()))) {
                return null;
            }

            $audience = $token->claims()->get('aud');
            $clientId = is_array($audience) ? ($audience[0] ?? null) : $audience;
            $subject = $token->claims()->get('sub');

            return $clientId !== null ? ['aud' => (string) $clientId, 'sub' => is_string($subject) ? $subject : null] : null;
        } catch (Throwable) {
            // A malformed/unparseable id_token_hint is just a hint that
            // failed - not a reason to fail the whole request.
            return null;
        }
    }

    /**
     * Only ever returns a URI matching one the resolved client itself
     * registered (App\Models\PassportClient::post_logout_redirect_uris) - an
     * unknown client, no client at all, or any URI matching nothing means
     * falling back to the realm's own login page instead (see __invoke()),
     * since honoring an arbitrary post_logout_redirect_uri would be an open
     * redirect. A registered entry may end in `*` after a path slash, see
     * PostLogoutRedirectPattern.
     */
    private function validatedRedirectUri(Request $request, ?PassportClient $client): ?string
    {
        $requested = $request->string('post_logout_redirect_uri')->toString();

        if (! $requested || ! $client) {
            return null;
        }

        if (! PostLogoutRedirectPattern::matchesAny($client->post_logout_redirect_uris ?? [], $requested)) {
            return null;
        }

        return $requested;
    }

    private function withState(string $uri, Request $request): string
    {
        if (! $request->filled('state')) {
            return $uri;
        }

        return $uri.(str_contains($uri, '?') ? '&' : '?').'state='.urlencode($request->string('state')->toString());
    }
}
