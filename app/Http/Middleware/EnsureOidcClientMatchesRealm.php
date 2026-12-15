<?php

namespace App\Http\Middleware;

use App\Ldap\Community;
use App\Models\PassportClient;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * OIDC clients are bound to the realm they were registered under
 * (PassportClient::community_uid) - only accounts authenticating through
 * that same realm's {realm}/oauth/* endpoints may use them. Applied to the
 * realm-prefixed authorize/token routes, comparing the resolved client's own
 * community_uid against the {realm} route parameter, the same pattern
 * DenyAdminRealm already uses for the community-management routes.
 */
class EnsureOidcClientMatchesRealm
{
    /**
     * @param  Closure(Request):Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $realm = $request->route('realm');
        abort_unless($realm instanceof Community, 404);

        $clientId = $this->clientId($request);

        if (! is_string($clientId) || $clientId === '') {
            Log::warning('OIDC request rejected: no client_id given', ['realm' => $realm->getShortCode(), 'path' => $request->path()]);

            return $this->reject($request, 401);
        }

        $client = PassportClient::find($clientId);

        if ($client === null) {
            Log::warning('OIDC request rejected: unknown client_id', ['realm' => $realm->getShortCode(), 'client_id' => $clientId, 'path' => $request->path()]);

            return $this->reject($request, 401);
        }

        if ($client->community_uid !== $realm->getShortCode()) {
            Log::warning('OIDC request rejected: client bound to a different realm', [
                'realm' => $realm->getShortCode(),
                'client_id' => $clientId,
                'client_realm' => $client->community_uid,
                'path' => $request->path(),
            ]);

            return $this->reject($request, 403);
        }

        return $next($request);
    }

    /**
     * The authorize page is a browser page; token, introspection and revocation
     * answer clients, in RFC 6749 §5.2 form. A client of another realm does not
     * exist for this realm, so it is invalid_client there as well.
     */
    private function reject(Request $request, int $browserStatus): Response
    {
        abort_if($request->isMethod('GET'), $browserStatus);

        $response = response()->json(['error' => 'invalid_client'], 401, ['Cache-Control' => 'no-store']);

        // MUST when the client tried HTTP Basic
        if ($request->getUser() !== null) {
            $response->headers->set('WWW-Authenticate', 'Basic');
        }

        return $response;
    }

    // Same source as League: query on authorize, body on token, else HTTP Basic
    private function clientId(Request $request): mixed
    {
        $value = $request->isMethod('GET')
            ? $request->query->all()['client_id'] ?? null
            : $request->request->all()['client_id'] ?? null;

        if (is_string($value)) {
            $value = trim($value);
        }

        return $value === null || $value === '' ? $request->getUser() : $value;
    }
}
