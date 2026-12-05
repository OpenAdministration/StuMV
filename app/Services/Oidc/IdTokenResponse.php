<?php

namespace App\Services\Oidc;

use App\Ldap\Community;
use App\Models\PassportClient;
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
 *   so a relying party can correlate which of a user's sessions ended. The
 *   access token identifier already equals the persisted Token::id
 *   (Laravel\Passport\Bridge\AccessTokenRepository::persistNewAccessToken()
 *   saves it as the row's primary key before this response is built), which is
 *   exactly the value BackChannelLogoutTokenBuilder is given at logout time.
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
    #[\Override]
    protected function getBuilder(
        AccessTokenEntityInterface $accessToken,
        IdentityEntityInterface $userEntity
    ): Builder {
        $builder = parent::getBuilder($accessToken, $userEntity)
            ->withClaim('sid', $accessToken->getIdentifier());

        $client = PassportClient::find($accessToken->getClient()->getIdentifier());

        if ($client?->community_uid !== null) {
            $builder = $builder->issuedBy(Community::issuerFor($client->community_uid));
        }

        $payload = $this->authCodePayload();

        if ($authTime = $payload['auth_time'] ?? null) {
            $builder = $builder->withClaim('auth_time', $authTime);
        }

        // RFC 8176 values, e.g. ["pwd", "otp"]; absent for identity provider logins.
        if (is_array($amr = $payload['amr'] ?? null) && $amr !== []) {
            $builder = $builder->withClaim('amr', array_values($amr));
        }

        return $builder;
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
