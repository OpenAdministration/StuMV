<?php

namespace App\Http\Controllers\Oidc;

use App\Http\Controllers\Controller;
use App\Ldap\Community;
use App\Models\PassportClient;
use App\Services\Oidc\AccessTokenVerifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Laravel\Passport\AccessToken;
use Laravel\Passport\Bridge\ClientRepository;

/**
 * RFC 7662 OAuth 2.0 Token Introspection.
 */
class IntrospectionController extends Controller
{
    public function __construct(
        private readonly AccessTokenVerifier $accessTokenVerifier,
        private readonly ClientRepository $clientRepository,
    ) {}

    public function __invoke(Request $request, Community $realm): JsonResponse
    {
        $clientId = (string) ($request->input('client_id') ?? $request->getUser());
        $clientSecret = (string) ($request->input('client_secret') ?? $request->getPassword());

        $client = PassportClient::find($clientId);

        if (! $client || $client->community_uid !== $realm->getShortCode()) {
            Log::warning('OIDC introspection rejected: unknown or wrong-realm client', ['client_id' => $clientId, 'realm' => $realm->getShortCode()]);

            return $this->invalidClient();
        }

        if (! $this->clientRepository->validateClient($clientId, $clientSecret, null)) {
            Log::warning('OIDC introspection rejected: client authentication failed', ['client_id' => $clientId, 'realm' => $realm->getShortCode()]);

            return $this->invalidClient();
        }

        $token = (string) $request->input('token', '');

        if ($token === '') {
            return response()->json(['error' => 'invalid_request'], 400);
        }

        $accessToken = $this->accessTokenVerifier->verify($token);

        if ($accessToken === null || (string) $accessToken->oauth_client_id !== (string) $client->getKey()) {
            // only the token's own client may introspect it (RFC 7662 §4), and it can't tell another's from an invalid one
            Log::info('OIDC introspection: token inactive', ['client_id' => $clientId, 'realm' => $realm->getShortCode()]);

            return response()->json(['active' => false]);
        }

        Log::info('OIDC introspection: token active', ['client_id' => $clientId, 'token_client_id' => $accessToken->oauth_client_id, 'realm' => $realm->getShortCode()]);

        return response()->json($this->activeResponse($accessToken, $realm));
    }

    /**
     * @param  AccessToken<mixed>  $accessToken
     * @return array<string, mixed>
     */
    private function activeResponse(AccessToken $accessToken, Community $realm): array
    {
        $response = [
            'active' => true,
            'scope' => implode(' ', $accessToken->oauth_scopes ?? []),
            'client_id' => $accessToken->oauth_client_id,
            'token_type' => 'Bearer',
            'iss' => Community::issuerFor($realm->getShortCode()),
            'aud' => $accessToken->oauth_client_id,
            'exp' => $accessToken->expires_at?->timestamp,
            'iat' => $accessToken->created_at?->timestamp,
        ];

        if (! empty($accessToken->oauth_user_id)) {
            $identity = resolve(config('openid.repositories.identity'))->getByIdentifier((string) $accessToken->oauth_user_id);

            if ($identity) {
                $response['sub'] = $identity->getIdentifier();
                $response['username'] = $identity->getClaims()['preferred_username'] ?? null;
            }
        }

        return array_filter($response, fn ($value): bool => $value !== null);
    }

    private function invalidClient(): JsonResponse
    {
        return response()->json(['error' => 'invalid_client'], 401);
    }
}
