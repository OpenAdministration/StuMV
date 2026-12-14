<?php

namespace App\Http\Controllers\Oidc;

use App\Http\Controllers\Controller;
use App\Http\Middleware\AuthenticateOidcBearer;
use App\Ldap\Community;
use App\Models\PassportClient;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Passport\AccessToken;
use OpenIDConnect\ClaimExtractor;

/**
 * Replacement for OpenIDConnect\Laravel\UserInfoController - that one stamps
 * `sub` from User::current()->getAuthIdentifier(), the local `user.id`
 * primary key. App\Entities\IdentityEntity::setIdentifier() already uses the
 * LDAP entryUUID as this identity's identifier for the id_token's own `sub`
 * claim; a relying party is entitled to expect the same `sub` from both, so
 * this reuses $identity->getIdentifier() instead of duplicating that value.
 */
class UserInfoController extends Controller
{
    public function __invoke(Request $request, Community $realm, ClaimExtractor $claimExtractor): JsonResponse
    {
        $token = User::current()->token();
        if (! $token instanceof AccessToken) {
            return AuthenticateOidcBearer::error('invalid_token');
        }

        // 'auth:api' (applied on this route) only proves the token itself is
        // valid - not that it belongs to this realm. All access tokens are
        // signed with the same server-wide key regardless of realm, so
        // without this check, a token issued under realm A's client would
        // also resolve fine at realm B's own /oauth/userinfo URL.
        $client = PassportClient::find($token->oauth_client_id);
        if (! $client || $client->community_uid !== $realm->getShortCode()) {
            return AuthenticateOidcBearer::error('invalid_token');
        }

        // OIDC Core §5.3: UserInfo is for tokens granted the openid scope
        if (! in_array('openid', $token->oauth_scopes, true)) {
            return AuthenticateOidcBearer::error('insufficient_scope', 403);
        }

        $identity = resolve(config('openid.repositories.identity'))
            ->getByIdentifier((string) User::current()->getAuthIdentifier());

        $claims = $claimExtractor->extract($token->oauth_scopes, $identity->getClaims());

        $claims['sub'] = $identity->getIdentifier();

        return response()->json($claims);
    }
}
