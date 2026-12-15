<?php

namespace App\Services\Oidc;

use App\Ldap\Community;
use App\Models\PassportClient;
use DateTimeImmutable;
use Illuminate\Support\Str;
use Lcobucci\JWT\Configuration;
use Lcobucci\JWT\UnencryptedToken;

/**
 * Builds the signed logout_token sent to a client's back_channel_logout_uri
 * per the OpenID Connect Back-Channel Logout 1.0 spec (§2.4).
 */
class BackChannelLogoutTokenBuilder
{
    /**
     * Signed with the same RSA key pair Passport already uses for id_tokens
     * (see App\Providers\Oidc\PassportServiceProvider::makeAuthorizationServer()),
     * so it verifies against the same JWKS StuMV already publishes at
     * {realm}/oauth/jwks.
     *
     * $sid is the same value App\Services\Oidc\IdTokenResponse put in the
     * `sid` claim of this session's id_tokens (the login token's id, kept
     * across refreshes), so the client can tell which session ended.
     */
    public function build(PassportClient $client, string $userId, string $sid): UnencryptedToken
    {
        if ($userId === '') {
            throw new \InvalidArgumentException('A logout token needs a subject.');
        }
        $realm = $client->community_uid ?? throw new \InvalidArgumentException("Client {$client->getKey()} is not bound to a realm.");

        $config = Configuration::forSymmetricSigner(
            resolve(config('openid.signer')),
            SigningKeyFile::private(),
        );

        $builder = $config->builder();

        // Matches the 'kid' OpenIDConnect\Laravel\JwksController publishes on
        // the JWKS key and OpenIDConnect\IdTokenResponse stamps onto id_tokens
        // (both read the same config('openid.token_headers')) - without it,
        // a relying party whose JWT/JWKS library requires an exact 'kid'
        // match to select a signing key (rather than falling back to "the
        // only key in the set") can't verify this token's signature at all.
        foreach (config('openid.token_headers', []) as $key => $value) {
            $builder = $builder->withHeader($key, $value);
        }
        // Back-Channel Logout §2.4: explicit type, so it can't pass for an ID token
        $builder = $builder->withHeader('typ', 'logout+jwt');
        $issuedAt = new DateTimeImmutable('@'.time());

        return $builder
            ->issuedBy(Community::issuerFor($realm))
            ->permittedFor($client->getKey())
            ->relatedTo($userId)
            // Whole seconds, not `new DateTimeImmutable` (which carries
            // microseconds) - lcobucci/jwt's default ChainedFormatter
            // serializes a fractional-second claim as a JSON float, which
            // some relying-party JWT libraries fail to validate at all (see
            // config('openid.use_microseconds')'s doc comment).
            ->issuedAt($issuedAt)
            // exp is REQUIRED (§2.4); the token is delivered right away
            ->expiresAt($issuedAt->modify('+2 minutes'))
            ->identifiedBy((string) Str::uuid())
            ->withClaim('sid', $sid)
            ->withClaim('events', [
                'http://schemas.openid.net/event/backchannel-logout' => new \stdClass,
            ])
            ->getToken($config->signer(), $config->signingKey());
    }
}
