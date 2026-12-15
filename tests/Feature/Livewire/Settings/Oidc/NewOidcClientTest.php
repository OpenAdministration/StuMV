<?php

use App\Ldap\Community;
use App\Livewire\Settings\Oidc\NewOidcClient;
use App\Models\PassportClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

test('a new authorization-code client can be registered', function (): void {
    $community = newCommunity();
    actingAsAdmin($community);

    Livewire::test(NewOidcClient::class, ['realm' => $community])
        ->set('name', 'My SSO App')
        ->set('redirectUris', "https://app.example.com/callback\nhttps://app.example.com/other-callback")
        ->set('scopes', ['openid', 'profile', 'email'])
        ->call('save');

    $client = PassportClient::where('name', 'My SSO App')->firstOrFail();

    expect($client->grant_types)->toBe(['authorization_code', 'refresh_token'])
        ->and($client->redirect_uris)->toBe(['https://app.example.com/callback', 'https://app.example.com/other-callback'])
        ->and($client->scopes)->toBe(['openid', 'profile', 'email'])
        ->and($client->community_uid)->toBe($community->getShortCode())
        ->and($client->revoked)->toBeFalse();
});

test('blank lines in the redirect URIs field are ignored', function (): void {
    $community = newCommunity();
    actingAsAdmin($community);

    Livewire::test(NewOidcClient::class, ['realm' => $community])
        ->set('name', 'My SSO App')
        ->set('redirectUris', "https://app.example.com/callback\n\n\n")
        ->set('scopes', ['openid'])
        ->call('save');

    $client = PassportClient::where('name', 'My SSO App')->firstOrFail();

    expect($client->redirect_uris)->toBe(['https://app.example.com/callback']);
});

test('the plaintext secret is shown once after creation', function (): void {
    $community = newCommunity();
    actingAsAdmin($community);

    Livewire::test(NewOidcClient::class, ['realm' => $community])
        ->set('name', 'My SSO App')
        ->set('redirectUris', 'https://app.example.com/callback')
        ->set('scopes', ['openid'])
        ->call('save')
        ->assertSet('createdClientId', fn ($id) => filled($id))
        ->assertSet('createdClientSecret', fn ($secret) => filled($secret));
});

test('registering a client requires a name', function (): void {
    $community = newCommunity();
    actingAsAdmin($community);

    Livewire::test(NewOidcClient::class, ['realm' => $community])
        ->set('name', '')
        ->set('redirectUris', 'https://app.example.com/callback')
        ->set('scopes', ['openid'])
        ->call('save')
        ->assertHasErrors(['name' => 'required']);
});

test('registering a client requires at least one redirect URI', function (): void {
    $community = newCommunity();
    actingAsAdmin($community);

    Livewire::test(NewOidcClient::class, ['realm' => $community])
        ->set('name', 'My SSO App')
        ->set('redirectUris', "\n\n")
        ->set('scopes', ['openid'])
        ->call('save')
        ->assertHasErrors(['redirectUris']);
});

test('registering a client rejects a redirect URI that is not a valid URL', function (): void {
    $community = newCommunity();
    actingAsAdmin($community);

    Livewire::test(NewOidcClient::class, ['realm' => $community])
        ->set('name', 'My SSO App')
        ->set('redirectUris', 'not-a-url')
        ->set('scopes', ['openid'])
        ->call('save')
        ->assertHasErrors(['redirectUris']);
});

test('registering a client rejects a redirect URI containing a wildcard', function (): void {
    $community = newCommunity();
    actingAsAdmin($community);

    Livewire::test(NewOidcClient::class, ['realm' => $community])
        ->set('name', 'My SSO App')
        ->set('redirectUris', 'https://app.example.com/*')
        ->set('scopes', ['openid'])
        ->call('save')
        ->assertHasErrors(['redirectUris']);
});

test('registering a client accepts a post-logout redirect URI containing a wildcard', function (): void {
    $community = newCommunity();
    actingAsAdmin($community);

    Livewire::test(NewOidcClient::class, ['realm' => $community])
        ->set('name', 'My SSO App')
        ->set('redirectUris', 'https://app.example.com/callback')
        ->set('postLogoutRedirectUris', 'https://app.example.com/*')
        ->set('scopes', ['openid'])
        ->call('save')
        ->assertHasNoErrors();

    $client = PassportClient::where('name', 'My SSO App')->firstOrFail();

    expect($client->post_logout_redirect_uris)->toBe(['https://app.example.com/*']);
});

test('registering a client rejects a post-logout wildcard that leaves the host open', function (): void {
    $community = newCommunity();
    actingAsAdmin($community);

    Livewire::test(NewOidcClient::class, ['realm' => $community])
        ->set('name', 'My SSO App')
        ->set('redirectUris', 'https://app.example.com/callback')
        ->set('postLogoutRedirectUris', 'https://app.example.com*')
        ->set('scopes', ['openid'])
        ->call('save')
        ->assertHasErrors('postLogoutRedirectUris');

    expect(PassportClient::where('name', 'My SSO App')->exists())->toBeFalse();
});

test('registering a client requires at least one scope', function (): void {
    $community = newCommunity();
    actingAsAdmin($community);

    Livewire::test(NewOidcClient::class, ['realm' => $community])
        ->set('name', 'My SSO App')
        ->set('redirectUris', 'https://app.example.com/callback')
        ->set('scopes', [])
        ->call('save')
        ->assertHasErrors(['scopes' => 'required']);
});

test('registering a client rejects the iban scope', function (): void {
    // No IBAN data is stored anywhere in this app (LDAP or DB) - the scope
    // was removed rather than ever exposing a permanently-null claim.
    $community = newCommunity();
    actingAsAdmin($community);

    Livewire::test(NewOidcClient::class, ['realm' => $community])
        ->set('name', 'My SSO App')
        ->set('redirectUris', 'https://app.example.com/callback')
        ->set('scopes', ['iban'])
        ->call('save')
        ->assertHasErrors(['scopes.0']);
});

test('registering a client accepts the address scope', function (): void {
    $community = newCommunity();
    actingAsAdmin($community);

    Livewire::test(NewOidcClient::class, ['realm' => $community])
        ->set('name', 'My SSO App')
        ->set('redirectUris', 'https://app.example.com/callback')
        ->set('scopes', ['address'])
        ->call('save')
        ->assertHasNoErrors();

    $client = PassportClient::where('name', 'My SSO App')->firstOrFail();

    expect($client->scopes)->toBe(['address']);
});

test('a new client defaults to requiring authorization consent', function (): void {
    $community = newCommunity();
    actingAsAdmin($community);

    Livewire::test(NewOidcClient::class, ['realm' => $community])
        ->set('name', 'My SSO App')
        ->set('redirectUris', 'https://app.example.com/callback')
        ->set('scopes', ['openid'])
        ->call('save');

    $client = PassportClient::where('name', 'My SSO App')->firstOrFail();

    expect($client->requires_consent)->toBeTrue();
});

test('a client can be registered to skip the authorization prompt', function (): void {
    $community = newCommunity();
    actingAsAdmin($community);

    Livewire::test(NewOidcClient::class, ['realm' => $community])
        ->set('name', 'My SSO App')
        ->set('redirectUris', 'https://app.example.com/callback')
        ->set('scopes', ['openid'])
        ->set('requiresConsent', false)
        ->call('save');

    $client = PassportClient::where('name', 'My SSO App')->firstOrFail();

    expect($client->requires_consent)->toBeFalse();
});

test('a client can be registered with a back-channel logout URI', function (): void {
    $community = newCommunity();
    actingAsAdmin($community);

    Livewire::test(NewOidcClient::class, ['realm' => $community])
        ->set('name', 'My SSO App')
        ->set('redirectUris', 'https://app.example.com/callback')
        ->set('scopes', ['openid'])
        ->set('backChannelLogoutUri', 'https://app.example.com/backchannel-logout')
        ->call('save')
        ->assertHasNoErrors();

    $client = PassportClient::where('name', 'My SSO App')->firstOrFail();

    expect($client->back_channel_logout_uri)->toBe('https://app.example.com/backchannel-logout');
});

test('the back-channel logout URI is optional', function (): void {
    $community = newCommunity();
    actingAsAdmin($community);

    Livewire::test(NewOidcClient::class, ['realm' => $community])
        ->set('name', 'My SSO App')
        ->set('redirectUris', 'https://app.example.com/callback')
        ->set('scopes', ['openid'])
        ->call('save')
        ->assertHasNoErrors();

    $client = PassportClient::where('name', 'My SSO App')->firstOrFail();

    expect($client->back_channel_logout_uri)->toBeNull();
});

test('registering a client rejects a back-channel logout URI that is not a valid URL', function (): void {
    $community = newCommunity();
    actingAsAdmin($community);

    Livewire::test(NewOidcClient::class, ['realm' => $community])
        ->set('name', 'My SSO App')
        ->set('redirectUris', 'https://app.example.com/callback')
        ->set('scopes', ['openid'])
        ->set('backChannelLogoutUri', 'not-a-url')
        ->call('save')
        ->assertHasErrors(['backChannelLogoutUri']);
});

test('a client can be registered with a description', function (): void {
    // Logo upload, service provider, imprint/terms/privacy links are
    // deliberately not part of this form - see App\Livewire\Settings\Oidc\EditOidcClientLogo's
    // doc comment and NewOidcClient::save()'s own comment for why they're
    // separate, edit-only fields instead.
    $community = newCommunity();
    actingAsAdmin($community);

    Livewire::test(NewOidcClient::class, ['realm' => $community])
        ->set('name', 'My SSO App')
        ->set('description', 'A tool for managing student union finances.')
        ->set('redirectUris', 'https://app.example.com/callback')
        ->set('scopes', ['openid'])
        ->call('save')
        ->assertHasNoErrors();

    $client = PassportClient::where('name', 'My SSO App')->firstOrFail();

    expect($client->description)->toBe('A tool for managing student union finances.');
});

test('the description, service provider, and imprint/terms/privacy links are optional and edit-only', function (): void {
    $community = newCommunity();
    actingAsAdmin($community);

    Livewire::test(NewOidcClient::class, ['realm' => $community])
        ->set('name', 'My SSO App')
        ->set('redirectUris', 'https://app.example.com/callback')
        ->set('scopes', ['openid'])
        ->call('save')
        ->assertHasNoErrors();

    $client = PassportClient::where('name', 'My SSO App')->firstOrFail();

    expect($client->description)->toBeNull()
        ->and($client->service_provider)->toBeNull()
        ->and($client->imprint_url)->toBeNull()
        ->and($client->terms_url)->toBeNull()
        ->and($client->privacy_policy_url)->toBeNull()
        ->and($client->logo_id)->toBeNull();
});

test('a non-admin cannot register an OIDC client', function (): void {
    $community = newCommunity();
    actingAsModerator($community);

    $this->get(route('realms.oidc-clients.new', ['realm' => $community->getShortCode()]))->assertForbidden();
});

test('a superadmin can register and edit an OIDC client in the admin realm', function (): void {
    actingAsSuperAdmin();

    $this->get(route('realms.oidc-clients.new', ['realm' => 'admin']))->assertOk();

    Livewire::test(NewOidcClient::class, ['realm' => Community::findOrFailByUid('admin')])
        ->set('name', 'Admin Tool')
        ->set('redirectUris', 'https://app.example.com/callback')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('created', true);

    $client = PassportClient::where('name', 'Admin Tool')->sole();
    expect($client->community_uid)->toBe('admin');

    $this->get(route('realms.oidc-clients.edit', ['realm' => 'admin', 'client' => $client]))->assertOk();
});
