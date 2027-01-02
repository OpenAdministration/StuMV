<?php

use App\Livewire\Settings\Api\ListApiClients;
use App\Models\PassportClient;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\ClientRepository;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function makeApiClient(string $uid, string $name, array $scopes = ['committees']): PassportClient
{
    $client = resolve(ClientRepository::class)->createClientCredentialsGrantClient($name);
    $client->forceFill(['community_uid' => $uid, 'scopes' => $scopes])->save();

    return $client;
}

test('only clients registered for this community are listed', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $otherCommunity = newCommunity();
    makeApiClient($uid, 'My Client');
    makeApiClient($otherCommunity->getShortCode(), 'Someone Elses Client');
    actingAsAdmin($community);

    Livewire::test(ListApiClients::class, ['realm' => $community])
        ->assertSee('My Client')
        ->assertDontSee('Someone Elses Client');
});

test('the search ignores case', function (): void {
    $community = newCommunity();
    makeApiClient($community->getShortCode(), 'StuFiS');
    makeApiClient($community->getShortCode(), 'Wiki');
    actingAsAdmin($community);

    Livewire::test(ListApiClients::class, ['realm' => $community])
        ->set('search', 'stufis')
        ->assertSee('StuFiS')
        ->assertDontSee('Wiki');
});

test('a client can be revoked', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $client = makeApiClient($uid, 'My Client');
    actingAsAdmin($community);

    Livewire::test(ListApiClients::class, ['realm' => $community])
        ->call('revokePrepare', $client->id)
        ->call('revokeCommit');

    expect($client->fresh()->revoked)->toBeTrue();
});

test('a revoked client can no longer authenticate against the directory API', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $client = makeApiClient($uid, 'My Client');
    actingAsAdmin($community);

    Livewire::test(ListApiClients::class, ['realm' => $community])
        ->call('revokePrepare', $client->id)
        ->call('revokeCommit');

    expect(resolve(ClientRepository::class)->findActive($client->id))->toBeNull();
});

test('a revoked client can be deleted', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $client = makeApiClient($uid, 'My Client');
    actingAsAdmin($community);

    Livewire::test(ListApiClients::class, ['realm' => $community])
        ->call('revokePrepare', $client->id)
        ->call('revokeCommit')
        ->call('deletePrepare', $client->id)
        ->call('deleteCommit');

    expect(PassportClient::find($client->id))->toBeNull();
});

test('a client of another community cannot be deleted', function (): void {
    $community = newCommunity();
    $otherCommunity = newCommunity();
    $client = makeApiClient($otherCommunity->getShortCode(), 'Someone Elses Client');
    actingAsAdmin($community);

    // Called on the instance: Livewire's test harness renders
    // ModelNotFoundException as a 404 instead of propagating it.
    expect(fn () => Livewire::test(ListApiClients::class, ['realm' => $community])
        ->instance()->deletePrepare($client->id))
        ->toThrow(ModelNotFoundException::class);

    expect(PassportClient::find($client->id))->not->toBeNull();
});

test('clicking the sorted column reverses the order, another column sorts ascending', function (): void {
    $community = newCommunity();
    actingAsAdmin($community);

    Livewire::test(ListApiClients::class, ['realm' => $community])
        ->call('sortBy', 'name')
        ->assertSet('sortDirection', 'desc')
        ->call('sortBy', 'revoked')
        ->assertSet('sortField', 'revoked')
        ->assertSet('sortDirection', 'asc');
});

test('revoking a client also revokes its tokens', function (): void {
    $community = newCommunity();
    $client = makeApiClient($community->getShortCode(), 'Wiki');
    $token = $client->tokens()->create(['id' => 'api-token', 'scopes' => [], 'revoked' => false, 'expires_at' => now()->addHour()]);
    actingAsAdmin($community);

    Livewire::test(ListApiClients::class, ['realm' => $community])
        ->call('revokePrepare', $client->id)
        ->call('revokeCommit');

    expect($token->fresh()->revoked)->toBeTrue();
});
