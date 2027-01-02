<?php

use App\Livewire\Settings\IdentityProvider\ListIdentityProviders;
use App\Models\RealmIdentityProvider;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

test('only this realm\'s identity providers are listed, not another realm\'s', function (): void {
    $community = newCommunity();
    $otherCommunity = newCommunity();
    makeIdentityProvider($community->getShortCode(), 'My IdP');
    makeIdentityProvider($otherCommunity->getShortCode(), 'Other Realm IdP');
    actingAsAdmin($community);

    Livewire::test(ListIdentityProviders::class, ['realm' => $community])
        ->assertSee('My IdP')
        ->assertDontSee('Other Realm IdP');
});

test('sortBy toggles direction and re-sorts providers descending', function (): void {
    $community = newCommunity();
    makeIdentityProvider($community->getShortCode(), 'Zebra IdP');
    makeIdentityProvider($community->getShortCode(), 'Apple IdP');
    actingAsAdmin($community);

    $component = Livewire::test(ListIdentityProviders::class, ['realm' => $community])
        ->assertSet('sortDirection', 'asc');

    $names = $component->viewData('providers')->pluck('name')->all();
    expect($names)->toBe(['Apple IdP', 'Zebra IdP']);

    $component->call('sortBy', 'name')->assertSet('sortDirection', 'desc');

    $names = $component->viewData('providers')->pluck('name')->all();
    expect($names)->toBe(['Zebra IdP', 'Apple IdP']);
});

test('a provider can be deleted, along with its logo', function (): void {
    Storage::fake('public');
    Storage::disk('public')->put('identity-provider-logos/logo.webp', 'fake-bytes');
    $community = newCommunity();
    $provider = makeIdentityProvider($community->getShortCode());
    $provider->forceFill(['logo_id' => 'logo.webp'])->save();
    actingAsAdmin($community);

    Livewire::test(ListIdentityProviders::class, ['realm' => $community])
        ->call('deletePrepare', $provider->id)
        ->call('deleteCommit');

    expect(RealmIdentityProvider::find($provider->id))->toBeNull();
    Storage::disk('public')->assertMissing('identity-provider-logos/logo.webp');
});

test('an admin cannot delete another realm\'s identity provider', function (): void {
    $community = newCommunity();
    $otherCommunity = newCommunity();
    $provider = makeIdentityProvider($otherCommunity->getShortCode(), 'Other Realm IdP');
    actingAsAdmin($community);

    // Called on the instance: Livewire's test harness renders
    // ModelNotFoundException as a 404 instead of propagating it.
    Livewire::test(ListIdentityProviders::class, ['realm' => $community])
        ->instance()->deletePrepare($provider->id);
})->throws(ModelNotFoundException::class);

test('a non-admin cannot view the identity provider list', function (): void {
    $community = newCommunity();
    actingAsModerator($community);

    $this->get(route('realms.identity-providers', ['realm' => $community->getShortCode()]))->assertForbidden();
});

test('the admin realm has no identity provider feature', function (): void {
    actingAsSuperAdmin();

    $this->get(route('realms.identity-providers', ['realm' => 'admin']))->assertNotFound();
});
