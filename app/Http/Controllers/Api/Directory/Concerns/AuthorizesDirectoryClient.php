<?php

namespace App\Http\Controllers\Api\Directory\Concerns;

use App\Ldap\Community;
use App\Models\PassportClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Passport\AccessToken;
use Laravel\Passport\Guards\TokenGuard;
use League\OAuth2\Server\ResourceServer;
use Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory;

trait AuthorizesDirectoryClient
{
    /**
     * The "client" middleware already guarantees the token has no human
     * resource owner; this confirms the authenticated client is the one
     * registered for the community being queried.
     */
    protected function authorizeClientForCommunity(Community $community): void
    {
        $guard = Auth::guard('api');
        $client = $guard instanceof TokenGuard ? $guard->client() : null;

        abort_unless($client instanceof PassportClient && $client->community_uid === $community->getShortCode(), 403);
    }

    /** Whether the request's token was granted $scope; the scope middleware does not keep the token around. */
    protected function tokenCan(Request $request, string $scope): bool
    {
        $psrRequest = resolve(ResourceServer::class)->validateAuthenticatedRequest((new PsrHttpFactory)->createRequest($request));

        return AccessToken::fromPsrRequest($psrRequest)->can($scope);
    }
}
