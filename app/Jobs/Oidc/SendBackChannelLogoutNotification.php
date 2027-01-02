<?php

namespace App\Jobs\Oidc;

use App\Models\PassportClient;
use App\Services\Oidc\BackChannelLogoutTokenBuilder;
use App\Support\Http\OutboundUrlGuard;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendBackChannelLogoutNotification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public PassportClient $client,
        public string $userId,
        public string $sid,
    ) {}

    /**
     * A client's endpoint being slow, unreachable, or erroring must never
     * break the user's own logout (see AuthenticatedSessionController::destroy(),
     * which dispatches this job) - log and move on rather than retry, since
     * the spec doesn't require guaranteed delivery.
     */
    public function handle(BackChannelLogoutTokenBuilder $tokenBuilder): void
    {
        $uri = $this->client->back_channel_logout_uri;
        if (blank($uri)) {
            return;
        }

        $logoutToken = $tokenBuilder->build($this->client, $this->userId, $this->sid);

        try {
            Http::asForm()
                ->withMiddleware(OutboundUrlGuard::middleware())
                ->withOptions(['allow_redirects' => false])
                ->timeout(5)
                ->post($uri, [
                    'logout_token' => $logoutToken->toString(),
                ])
                ->throw();
        } catch (Throwable $e) {
            Log::warning('Back-channel logout notification failed', [
                'client_id' => $this->client->getKey(),
                'uri' => $this->client->back_channel_logout_uri,
                'exception' => $e->getMessage(),
            ]);
        }
    }
}
