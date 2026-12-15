<?php

namespace App\Services\Oidc;

use App\Ldap\Community;
use App\Models\PassportClient;
use Laravel\Passport\Token;
use Lcobucci\JWT\Builder;
use League\OAuth2\Server\Entities\AccessTokenEntityInterface;
use OpenIDConnect\IdTokenResponse as BaseIdTokenResponse;
use OpenIDConnect\Interfaces\IdentityEntityInterface;
use OpenIDConnect\Laravel\LaravelCurrentRequestService;
use Throwable;

/**
 * Overrides what the base package gets wrong for a realm-scoped OP, plus
 * adds the `auth_time` claim it doesn't support at all:
 *
 * - `iss`: the base package's IssuedByGetter (config('openid.issuedBy'),
 *   defaulting to 'laravel') stamps just the app's scheme+host - it has no
 *   notion of realms at all. App\Http\Controllers\Oidc\RealmDiscoveryController
 *   advertises a realm-scoped issuer instead (App\Ldap\Community::issuerFor()),
 *   and a spec-compliant relying party that validates the id_token's `iss`
 *   against its discovery document's `issuer` (as Nextcloud's user_oidc does)
 *   rejects the token outright on that mismatch - it never surfaces as
 *   anything other than a generic "issuer doesn't match" error client-side,
 *   with nothing logged on this end, since nothing here ever threw.
 * - `sid`: the base package doesn't emit one at all.
 *   RealmDiscoveryController advertises backchannel_logout_session_supported:
 *   true, which per spec requires the id_token and the later logout_token
 *   (App\Services\Oidc\BackChannelLogoutTokenBuilder) to carry the same `sid`
 *   so a relying party can correlate which of a user's sessions ended. It is
 *   the id of the token issued at login (persisted as the row's primary key
 *   before this response is built) and stays the same across refreshes via
 *   the oidc_sid column, which App\Support\Auth\OidcLogoutNotifier reads.
 * - `auth_time`: required by spec whenever `max_age` was requested (see
 *   App\Http\Middleware\EnforceMaxAge) and useful even when it wasn't.
 *   App\Services\Oidc\CustomAuthCodeGrant stashed it into the auth code
 *   payload at /authorize time (this class's own instance-level session()
 *   read wouldn't work here - /oauth/token, where this builder actually
 *   runs, is normally called server-to-server by the client's own backend,
 *   with no user session/cookie attached at all), so this reads it back the
 *   same way the base class's own getExtraParams() already reads `nonce`
 *   back out of that same payload.
 */
class IdTokenResponse extends BaseIdTokenResponse
{
    /** An ID token describes an end-user; a client_credentials token has none. */
    #[\Override]
    protected function getExtraParams(AccessTokenEntityInterface $accessToken): array
    {
        if (in_array($accessToken->getUserIdentifier(), [null, ''], true)) {
            return ['scope' => implode(' ', array_map(fn ($scope): string => $scope->getIdentifier(), $accessToken->getScopes()))];
        }

        return parent::getExtraParams($accessToken);
    }

    #[\Override]
    protected function getBuilder(
        AccessTokenEntityInterface $accessToken,
        IdentityEntityInterface $userEntity
    ): Builder {
        $session = $this->loginSession($accessToken);

        $builder = parent::getBuilder($accessToken, $userEntity)
            ->withClaim('sid', $session['sid']);

        $client = PassportClient::find($accessToken->getClient()->getIdentifier());

        if ($client?->community_uid !== null) {
            $builder = $builder->issuedBy(Community::issuerFor($client->community_uid));
        }

        if ($session['auth_time'] !== null) {
            $builder = $builder->withClaim('auth_time', $session['auth_time']);
        }

        // RFC 8176 values, e.g. ["pwd", "otp"]; absent for identity provider logins.
        if ($session['amr'] !== []) {
            $builder = $builder->withClaim('amr', $session['amr']);
        }

        return $builder;
    }

    /**
     * sid, auth_time and amr describe the login, so a refreshed token keeps
     * those of the token it replaces; stored on the token row for the next
     * refresh and for back-channel logout.
     *
     * @return array{sid: string, auth_time: ?int, amr: list<string>}
     */
    private function loginSession(AccessTokenEntityInterface $accessToken): array
    {
        $tokenId = $accessToken->getIdentifier();
        $previous = $this->replacedToken();

        if ($previous instanceof Token) {
            $amr = json_decode((string) $previous->getAttribute('oidc_amr'), true);
            $session = [
                'sid' => (string) ($previous->getAttribute('oidc_sid') ?? $previous->getKey()),
                'auth_time' => is_numeric($authTime = $previous->getAttribute('oidc_auth_time')) ? (int) $authTime : null,
                'amr' => is_array($amr) ? array_values(array_filter($amr, is_string(...))) : [],
            ];
        } else {
            $payload = $this->authCodePayload();
            $amr = $payload['amr'] ?? null;
            $session = [
                'sid' => $tokenId,
                'auth_time' => is_numeric($authTime = $payload['auth_time'] ?? null) ? (int) $authTime : null,
                'amr' => is_array($amr) ? array_values(array_filter($amr, is_string(...))) : [],
            ];
        }

        Token::whereKey($tokenId)->update([
            'oidc_sid' => $session['sid'],
            'oidc_auth_time' => $session['auth_time'],
            'oidc_amr' => $session['amr'] === [] ? null : json_encode($session['amr']),
        ]);

        return $session;
    }

    /** The access token a refresh_token grant replaces, read from the refresh token itself. */
    private function replacedToken(): ?Token
    {
        $body = resolve(LaravelCurrentRequestService::class)->getRequest()->getParsedBody();

        if (! is_array($body) || ($body['grant_type'] ?? null) !== 'refresh_token' || ! is_string($body['refresh_token'] ?? null)) {
            return null;
        }

        try {
            $payload = json_decode($this->decrypt($body['refresh_token']), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return null;
        }

        $accessTokenId = is_array($payload) ? ($payload['access_token_id'] ?? null) : null;

        return is_string($accessTokenId) ? Token::find($accessTokenId) : null;
    }

    /** @return array<string, mixed> */
    private function authCodePayload(): array
    {
        $body = resolve(LaravelCurrentRequestService::class)->getRequest()->getParsedBody();

        if (! is_array($body) || ! isset($body['code'])) {
            return [];
        }

        try {
            $payload = json_decode($this->decrypt($body['code']), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return [];
        }

        return is_array($payload) ? $payload : [];
    }
}
