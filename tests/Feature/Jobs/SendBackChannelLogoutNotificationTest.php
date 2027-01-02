<?php

use App\Jobs\Oidc\SendBackChannelLogoutNotification;
use App\Models\PassportClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\ClientRepository;

uses(RefreshDatabase::class);

test('a client without a back-channel logout URI is not notified', function (): void {
    Http::fake();
    $client = PassportClient::find(resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('App', ['https://app.example.com/callback'])->id);

    dispatch_sync(new SendBackChannelLogoutNotification($client, 'user-1', 'sid-1'));

    Http::assertNothingSent();
});
