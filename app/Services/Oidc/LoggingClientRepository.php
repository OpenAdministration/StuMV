<?php

namespace App\Services\Oidc;

use App\Ldap\Community;
use App\Models\PassportClient;
use Illuminate\Support\Facades\Log;
use Laravel\Passport\Bridge\ClientRepository as BaseClientRepository;
use League\OAuth2\Server\Entities\ClientEntityInterface;

/**
 * League OAuth2 Server's own invalid_client response (thrown from
 * AbstractGrant::validateClient() when this returns false) is a deliberately
 * well-formed OAuth error - it never becomes an uncaught exception, so
 * Laravel's default exception logging never sees a failed client
 * authentication attempt at all. This logs *why* validateClient() rejected
 * one (client not found/revoked, no secret given, or secret mismatch) -
 * never the secret's actual value - so a real failure leaves a trace instead
 * of vanishing silently. Bound in place of the vendor repository in
 * App\Providers\AppServiceProvider::register().
 */
class LoggingClientRepository extends BaseClientRepository
{
    // League looks clients up by the client_id it actually uses, so the realm binding is enforced here
    #[\Override]
    public function getClientEntity(string $clientIdentifier): ?ClientEntityInterface
    {
        $record = $this->clients->findActive($clientIdentifier);
        $realm = request()->route('realm');

        if ($record instanceof PassportClient && (! $realm instanceof Community || $record->community_uid !== $realm->getShortCode())) {
            Log::warning('OIDC client rejected: bound to a different realm', [
                'client_id' => $clientIdentifier,
                'client_realm' => $record->community_uid,
                'realm' => $realm instanceof Community ? $realm->getShortCode() : null,
            ]);

            return null;
        }

        return parent::getClientEntity($clientIdentifier);
    }

    #[\Override]
    public function validateClient(string $clientIdentifier, ?string $clientSecret, ?string $grantType): bool
    {
        $record = $this->clients->findActive($clientIdentifier);

        // always a PassportClient, see Passport::useClientModel() in AuthServiceProvider
        if (! $record instanceof PassportClient) {
            Log::warning('OIDC client authentication failed: unknown or revoked client_id', [
                'client_id' => $clientIdentifier,
                'grant_type' => $grantType,
            ]);

            return false;
        }

        if (empty($clientSecret)) {
            Log::warning('OIDC client authentication failed: no client_secret was received', [
                'client_id' => $clientIdentifier,
                'grant_type' => $grantType,
            ]);

            return false;
        }

        if ($record->secret === null || ! $this->hasher->check($clientSecret, $record->secret)) {
            Log::warning('OIDC client authentication failed: client_secret did not match', [
                'client_id' => $clientIdentifier,
                'grant_type' => $grantType,
            ]);

            return false;
        }

        return true;
    }
}
