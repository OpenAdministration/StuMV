<?php

use App\Livewire\Settings\Oidc\ListOidcClients;
use App\Models\PassportClient;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\ClientRepository;
use Livewire\Livewire;
use Tests\Support\TestLdap;

uses(RefreshDatabase::class);

function makeOidcClient(string $name, string $communityUid, array $scopes = ['openid']): PassportClient
{
    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient($name, ['https://app.example.com/callback']);
    $client->forceFill(['community_uid' => $communityUid, 'scopes' => $scopes])->save();

    return $client;
}

test('only this realm\'s OIDC clients are listed, not its API clients or another realm\'s OIDC clients', function (): void {
    $community = newCommunity();
    $otherCommunity = newCommunity();
    makeOidcClient('My SSO App', $community->getShortCode());
    makeOidcClient('Other Realm SSO App', $otherCommunity->getShortCode());
    $directoryClient = resolve(ClientRepository::class)->createClientCredentialsGrantClient('Directory API Client');
    $directoryClient->forceFill(['community_uid' => $community->getShortCode()])->save();
    actingAsAdmin($community);

    Livewire::test(ListOidcClients::class, ['realm' => $community])
        ->assertSee('My SSO App')
        ->assertDontSee('Other Realm SSO App')
        ->assertDontSee('Directory API Client');
});

test('the search ignores case', function (): void {
    $community = newCommunity();
    makeOidcClient('Wiki', $community->getShortCode());
    makeOidcClient('Cloud', $community->getShortCode());
    actingAsAdmin($community);

    Livewire::test(ListOidcClients::class, ['realm' => $community])
        ->set('search', 'wIK')
        ->assertSee('Wiki')
        ->assertDontSee('Cloud');
});

test('a client can be revoked', function (): void {
    $community = newCommunity();
    $client = makeOidcClient('My SSO App', $community->getShortCode());
    actingAsAdmin($community);

    Livewire::test(ListOidcClients::class, ['realm' => $community])
        ->call('revokePrepare', $client->id)
        ->call('revokeCommit');

    expect($client->fresh()->revoked)->toBeTrue();
});

test('a revoked client can no longer authenticate', function (): void {
    $community = newCommunity();
    $client = makeOidcClient('My SSO App', $community->getShortCode());
    actingAsAdmin($community);

    Livewire::test(ListOidcClients::class, ['realm' => $community])
        ->call('revokePrepare', $client->id)
        ->call('revokeCommit');

    expect(resolve(ClientRepository::class)->findActive($client->id))->toBeNull();
});

test('an admin cannot revoke another realm\'s OIDC client', function (): void {
    $community = newCommunity();
    $otherCommunity = newCommunity();
    $client = makeOidcClient('Other Realm SSO App', $otherCommunity->getShortCode());
    actingAsAdmin($community);

    // Called on the instance: Livewire's test harness renders
    // ModelNotFoundException as a 404 instead of propagating it.
    Livewire::test(ListOidcClients::class, ['realm' => $community])
        ->instance()->revokePrepare($client->id);
})->throws(ModelNotFoundException::class);

test('a non-admin cannot view the OIDC client list', function (): void {
    $community = newCommunity();
    actingAsModerator($community);

    $this->get(route('realms.oidc-clients', ['realm' => $community->getShortCode()]))->assertForbidden();
});

test('a superadmin sees the OIDC clients of the admin realm only', function (): void {
    actingAsSuperAdmin();
    makeOidcClient('Admin Tool', 'admin');
    makeOidcClient('Community Wiki', newCommunity()->getShortCode());

    $this->get(route('realms.oidc-clients', ['realm' => 'admin']))
        ->assertOk()
        ->assertSee('Admin Tool')
        ->assertDontSee('Community Wiki');
});

test('a community admin cannot view the OIDC clients of the admin realm', function (): void {
    TestLdap::superAdmin();
    actingAsAdmin(newCommunity());

    $this->get(route('realms.oidc-clients', ['realm' => 'admin']))->assertForbidden();
});

test('clicking the sorted column reverses the order, another column sorts ascending', function (): void {
    $community = newCommunity();
    makeOidcClient('Alpha', $community->getShortCode());
    makeOidcClient('Beta', $community->getShortCode());
    actingAsAdmin($community);

    Livewire::test(ListOidcClients::class, ['realm' => $community])
        ->assertSeeInOrder(['Alpha', 'Beta'])
        ->call('sortBy', 'name')
        ->assertSet('sortDirection', 'desc')
        ->assertSeeInOrder(['Beta', 'Alpha'])
        ->call('sortBy', 'revoked')
        ->assertSet('sortField', 'revoked')
        ->assertSet('sortDirection', 'asc');
});

test('a client can be deleted together with its tokens', function (): void {
    $community = newCommunity();
    $client = makeOidcClient('My SSO App', $community->getShortCode());
    $user = actingAsAdmin($community);
    $client->tokens()->create([
        'id' => 'test-token', 'user_id' => $user->id, 'scopes' => [], 'revoked' => false, 'expires_at' => now()->addHour(),
    ]);

    Livewire::test(ListOidcClients::class, ['realm' => $community])
        ->call('deletePrepare', $client->id)
        ->assertSet('deleteClientName', 'My SSO App')
        ->call('deleteCommit')
        ->assertSet('deleteClientId', '');

    expect(PassportClient::find($client->id))->toBeNull()
        ->and($client->tokens()->count())->toBe(0);
});

test('closing the revoke dialog forgets the selected client', function (): void {
    $community = newCommunity();
    $client = makeOidcClient('My SSO App', $community->getShortCode());
    actingAsAdmin($community);

    Livewire::test(ListOidcClients::class, ['realm' => $community])
        ->call('revokePrepare', $client->id)
        ->call('close')
        ->assertSet('revokeClientId', '');

    expect($client->fresh()->revoked)->toBeFalse();
});
