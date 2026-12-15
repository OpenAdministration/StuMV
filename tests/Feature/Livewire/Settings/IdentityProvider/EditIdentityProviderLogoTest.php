<?php

use App\Livewire\Settings\IdentityProvider\EditIdentityProviderLogo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

test('an admin can upload a logo and it replaces the previous one', function (): void {
    Storage::fake('public');
    Storage::disk('public')->put('identity-provider-logos/old-logo.webp', 'fake-bytes');
    $community = newCommunity();
    $provider = makeIdentityProvider($community->getShortCode());
    $provider->forceFill(['logo_id' => 'old-logo.webp'])->save();
    actingAsAdmin($community);

    Livewire::test(EditIdentityProviderLogo::class, ['providerId' => $provider->id, 'realmUid' => $community->getShortCode()])
        ->set('logo', UploadedFile::fake()->image('logo.png', 100, 100))
        ->assertHasNoErrors();

    $logo = $provider->refresh()->logo_id;
    expect($logo)->not->toBeNull()->not->toBe('old-logo.webp');
    Storage::disk('public')->assertExists('identity-provider-logos/'.$logo);
    Storage::disk('public')->assertMissing('identity-provider-logos/old-logo.webp');
});

test('an SVG logo is stored without its scripts', function (): void {
    Storage::fake('public');
    $community = newCommunity();
    $provider = makeIdentityProvider($community->getShortCode());
    actingAsAdmin($community);

    Livewire::test(EditIdentityProviderLogo::class, ['providerId' => $provider->id, 'realmUid' => $community->getShortCode()])
        ->set('logo', UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><a href="javascript:alert(1)"><rect width="5" height="5"/></a></svg>'))
        ->assertHasNoErrors();

    $logo = $provider->refresh()->logo_id;
    expect($logo)->toEndWith('.svg')
        ->and(Storage::disk('public')->get("identity-provider-logos/$logo"))->toContain('<rect')->not->toContain('javascript');
});

test('an invalid file type is rejected and never reaches storage', function (): void {
    Storage::fake('public');
    $community = newCommunity();
    $provider = makeIdentityProvider($community->getShortCode());
    actingAsAdmin($community);

    Livewire::test(EditIdentityProviderLogo::class, ['providerId' => $provider->id, 'realmUid' => $community->getShortCode()])
        ->set('logo', UploadedFile::fake()->create('not-an-image.pdf', 10))
        ->assertHasErrors(['logo']);

    expect($provider->fresh()->logo_id)->toBeNull();
    Storage::disk('public')->assertDirectoryEmpty('identity-provider-logos');
});

test('a logo can be removed', function (): void {
    Storage::fake('public');
    Storage::disk('public')->put('identity-provider-logos/existing-logo.webp', 'fake-bytes');
    $community = newCommunity();
    $provider = makeIdentityProvider($community->getShortCode());
    $provider->forceFill(['logo_id' => 'existing-logo.webp'])->save();
    actingAsAdmin($community);

    Livewire::test(EditIdentityProviderLogo::class, ['providerId' => $provider->id, 'realmUid' => $community->getShortCode()])
        ->call('removeLogo');

    expect($provider->fresh()->logo_id)->toBeNull();
    Storage::disk('public')->assertMissing('identity-provider-logos/existing-logo.webp');
});

test('a non-admin can neither open nor use the logo upload', function (): void {
    Storage::fake('public');
    Storage::disk('public')->put('identity-provider-logos/existing-logo.webp', 'fake-bytes');
    $community = newCommunity();
    $provider = makeIdentityProvider($community->getShortCode());
    $provider->forceFill(['logo_id' => 'existing-logo.webp'])->save();

    actingAsModerator($community);
    Livewire::test(EditIdentityProviderLogo::class, ['providerId' => $provider->id, 'realmUid' => $community->getShortCode()])
        ->assertStatus(403);

    actingAsAdmin($community);
    $component = Livewire::test(EditIdentityProviderLogo::class, ['providerId' => $provider->id, 'realmUid' => $community->getShortCode()]);
    actingAsModerator($community);
    $component->call('removeLogo')->assertStatus(403);

    expect($provider->fresh()->logo_id)->toBe('existing-logo.webp');
});

test('another realm\'s provider cannot be reached', function (): void {
    $community = newCommunity();
    $provider = makeIdentityProvider(newCommunity()->getShortCode());
    actingAsAdmin($community);

    Livewire::test(EditIdentityProviderLogo::class, ['providerId' => $provider->id, 'realmUid' => $community->getShortCode()])
        ->assertStatus(404);
});
