<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use Laravel\Passport\Token;
use Lcobucci\JWT\Configuration;
use Lcobucci\JWT\Signer\Key\InMemory;
use Lcobucci\JWT\Signer\Rsa\Sha256;

uses(RefreshDatabase::class);

/**
 * A real, signed id_token_hint - same key pair EndSessionController verifies
 * against (Passport's own oauth-private/public.key, see
 * App\Services\Oidc\BackChannelLogoutTokenBuilder for the equivalent
 * logout_token construction).
 */
function makeIdTokenHint(string $clientId, User $user): string
{
    $config = Configuration::forAsymmetricSigner(
        new Sha256,
        InMemory::file(Passport::keyPath('oauth-private.key')),
        InMemory::file(Passport::keyPath('oauth-public.key')),
    );

    return $config->builder()
        ->permittedFor($clientId)
        ->relatedTo((string) $user->uid)
        ->getToken($config->signer(), $config->signingKey())
        ->toString();
}

test('a valid id_token_hint and registered post_logout_redirect_uri end the session and redirect back with state', function (): void {
    Http::fake();

    $community = newCommunity();
    $uid = $community->getShortCode();
    $user = actingAsMember($community);

    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('My SSO App', ['https://app.example.com/callback']);
    $client->forceFill([
        'community_uid' => $uid,
        'post_logout_redirect_uris' => ['https://app.example.com/logged-out'],
    ])->save();

    $response = $this->get(route('realm.openid.end_session', [
        'realm' => $uid,
        'id_token_hint' => makeIdTokenHint($client->id, $user),
        'post_logout_redirect_uri' => 'https://app.example.com/logged-out',
        'state' => 'xyz123',
    ]));

    $response->assertRedirect('https://app.example.com/logged-out?state=xyz123');
    $this->assertGuest();
});

test('a wildcard post_logout_redirect_uri matches any suffix', function (): void {
    Http::fake();

    $community = newCommunity();
    $uid = $community->getShortCode();
    $user = actingAsMember($community);

    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('My SSO App', ['https://app.example.com/callback']);
    $client->forceFill([
        'community_uid' => $uid,
        'post_logout_redirect_uris' => ['https://app.example.com/*'],
    ])->save();

    $response = $this->get(route('realm.openid.end_session', [
        'realm' => $uid,
        'id_token_hint' => makeIdTokenHint($client->id, $user),
        'post_logout_redirect_uri' => 'https://app.example.com/any/nested/path',
    ]));

    $response->assertRedirect('https://app.example.com/any/nested/path');
    $this->assertGuest();
});

test('a wildcard post_logout_redirect_uri does not match a different host', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $user = actingAsMember($community);

    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('My SSO App', ['https://app.example.com/callback']);
    $client->forceFill([
        'community_uid' => $uid,
        'post_logout_redirect_uris' => ['https://app.example.com/*'],
    ])->save();

    $response = $this->get(route('realm.openid.end_session', [
        'realm' => $uid,
        'id_token_hint' => makeIdTokenHint($client->id, $user),
        'post_logout_redirect_uri' => 'https://evil.example.com/steal-me',
    ]));

    $response->assertRedirect(route('realm.login', ['realm' => $uid]));
    $this->assertGuest();
});

test('a wildcard right after the host does not match a lookalike host', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $user = actingAsMember($community);

    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('My SSO App', ['https://app.example.com/callback']);
    $client->forceFill([
        'community_uid' => $uid,
        'post_logout_redirect_uris' => ['https://app.example.com*'],
    ])->save();

    $response = $this->get(route('realm.openid.end_session', [
        'realm' => $uid,
        'id_token_hint' => makeIdTokenHint($client->id, $user),
        'post_logout_redirect_uri' => 'https://app.example.com.evil.tld/steal-me',
    ]));

    $response->assertRedirect(route('realm.login', ['realm' => $uid]));
});

test('a post_logout_redirect_uri the client never registered is never honored', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $user = actingAsMember($community);

    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('My SSO App', ['https://app.example.com/callback']);
    $client->forceFill([
        'community_uid' => $uid,
        'post_logout_redirect_uris' => ['https://app.example.com/logged-out'],
    ])->save();

    $response = $this->get(route('realm.openid.end_session', [
        'realm' => $uid,
        'id_token_hint' => makeIdTokenHint($client->id, $user),
        'post_logout_redirect_uri' => 'https://evil.example.com/steal-me',
    ]));

    $response->assertRedirect(route('realm.login', ['realm' => $uid]));
    $this->assertGuest();
});

test('a client_id param alone (no id_token_hint) asks first, then resolves the client', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    actingAsMember($community);

    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('My SSO App', ['https://app.example.com/callback']);
    $client->forceFill([
        'community_uid' => $uid,
        'post_logout_redirect_uris' => ['https://app.example.com/logged-out'],
    ])->save();

    $this->withSession(['_token' => 'csrf-token'])->get(route('realm.openid.end_session', [
        'realm' => $uid,
        'client_id' => $client->id,
        'post_logout_redirect_uri' => 'https://app.example.com/logged-out',
        'state' => 'xyz123',
    ]))
        ->assertOk()
        ->assertSee(__('auth.confirm_logout_title'))
        ->assertSee('name="client_id" value="'.$client->id.'"', false)
        ->assertSee('name="state" value="xyz123"', false);
    $this->assertAuthenticated();

    $this->post(route('realm.openid.end_session', ['realm' => $uid]), [
        '_token' => 'csrf-token',
        'logout_confirmed' => '1',
        'client_id' => $client->id,
        'post_logout_redirect_uri' => 'https://app.example.com/logged-out',
        'state' => 'xyz123',
    ])->assertRedirect('https://app.example.com/logged-out?state=xyz123');
    $this->assertGuest();
});

test('a confirmation without the session\'s CSRF token logs nobody out', function (?string $token): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    actingAsMember($community);

    $this->withSession(['_token' => 'csrf-token'])
        ->post(route('realm.openid.end_session', ['realm' => $uid]), array_filter(['_token' => $token, 'logout_confirmed' => '1']))
        ->assertOk()
        ->assertSee(__('auth.confirm_logout_title'));
    $this->assertAuthenticated();
})->with(['missing' => [null], 'wrong' => ['forged']]);

test('an id_token_hint for another user asks first', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    actingAsMember($community);
    $other = User::factory()->create();
    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('My SSO App', ['https://app.example.com/callback']);
    $client->forceFill(['community_uid' => $uid])->save();

    $this->get(route('realm.openid.end_session', ['realm' => $uid, 'id_token_hint' => makeIdTokenHint($client->id, $other)]))
        ->assertOk()
        ->assertSee(__('auth.confirm_logout_title'));
    $this->assertAuthenticated();
});

test('a client_id that contradicts the id_token_hint trusts neither', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $user = actingAsMember($community);
    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('My SSO App', ['https://app.example.com/callback']);
    $client->forceFill(['community_uid' => $uid, 'post_logout_redirect_uris' => ['https://app.example.com/logged-out']])->save();
    $other = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('Other App', ['https://other.example.com/callback']);
    $other->forceFill(['community_uid' => $uid, 'post_logout_redirect_uris' => ['https://other.example.com/logged-out']])->save();

    $this->get(route('realm.openid.end_session', [
        'realm' => $uid,
        'id_token_hint' => makeIdTokenHint($client->id, $user),
        'client_id' => $other->id,
        'post_logout_redirect_uri' => 'https://other.example.com/logged-out',
    ]))
        ->assertOk()
        ->assertDontSee('other.example.com');
    $this->assertAuthenticated();
});

test('a guest with no active session hitting end_session still redirects to a validated uri without error', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();

    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('My SSO App', ['https://app.example.com/callback']);
    $client->forceFill([
        'community_uid' => $uid,
        'post_logout_redirect_uris' => ['https://app.example.com/logged-out'],
    ])->save();

    $response = $this->get(route('realm.openid.end_session', [
        'realm' => $uid,
        'client_id' => $client->id,
        'post_logout_redirect_uri' => 'https://app.example.com/logged-out',
    ]));

    $response->assertRedirect('https://app.example.com/logged-out');
    $this->assertGuest();
});

test('no post_logout_redirect_uri at all falls back to the realm login page', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    actingAsMember($community);

    $this->withSession(['_token' => 'csrf-token'])
        ->post(route('realm.openid.end_session', ['realm' => $uid]), ['_token' => 'csrf-token', 'logout_confirmed' => '1'])
        ->assertRedirect(route('realm.login', ['realm' => $uid]));
    $this->assertGuest();
});

test('a bare link or image cannot log anyone out', function (): void {
    $community = newCommunity();
    actingAsMember($community);

    $this->get(route('realm.openid.end_session', ['realm' => $community->getShortCode()]))
        ->assertOk()
        ->assertSee(__('auth.confirm_logout_title'));
    $this->assertAuthenticated();
});

test('a malformed id_token_hint is ignored rather than erroring', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    actingAsMember($community);

    $response = $this->get(route('realm.openid.end_session', [
        'realm' => $uid,
        'id_token_hint' => 'not-a-real-jwt',
    ]));

    $response->assertOk()->assertSee(__('auth.confirm_logout_title'));
    $this->assertAuthenticated();
});

test('ending a session via end_session also notifies other clients via back-channel logout', function (): void {
    Http::fake();

    $community = newCommunity();
    $uid = $community->getShortCode();
    $user = actingAsMember($community);

    $rpClient = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('My SSO App', ['https://app.example.com/callback']);
    $rpClient->forceFill(['community_uid' => $uid])->save();

    $otherClient = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('Other App', ['https://other.example.com/callback']);
    $otherClient->forceFill([
        'community_uid' => $uid,
        'back_channel_logout_uri' => 'https://other.example.com/backchannel-logout',
    ])->save();
    Token::create([
        'id' => Str::random(80),
        'user_id' => $user->id,
        'client_id' => $otherClient->id,
        'scopes' => ['openid'],
        'revoked' => false,
        'expires_at' => now()->addHour(),
    ]);

    // Captured before the request, not inline as assertRedirect()'s argument -
    // the back-channel job (deferred via ->afterResponse(), see
    // App\Support\Auth\EndsAuthenticatedSession) calls Community::issuerFor(),
    // which forces the URL generator to https as a side effect; evaluating
    // route() after the request would pick that up and no longer match the
    // response's own (unforced, plain http in this test) redirect.
    $expectedRedirect = route('realm.login', ['realm' => $uid]);

    $this->get(route('realm.openid.end_session', [
        'realm' => $uid,
        'id_token_hint' => makeIdTokenHint($rpClient->id, $user),
    ]))->assertRedirect($expectedRedirect);

    Http::assertSent(fn ($request): bool => $request->url() === 'https://other.example.com/backchannel-logout');
});

test('an id_token_hint signed by another key does not name the client', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $user = actingAsMember($community);
    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('My SSO App', ['https://app.example.com/callback']);
    $client->forceFill(['community_uid' => $uid, 'post_logout_redirect_uris' => ['https://app.example.com/logged-out']])->save();
    [$foreignKey] = makeRsaKeyPairAndJwks();
    $config = Configuration::forAsymmetricSigner(new Sha256, InMemory::plainText($foreignKey), InMemory::file(Passport::keyPath('oauth-public.key')));
    $hint = $config->builder()->permittedFor($client->id)->relatedTo((string) $user->uid)->getToken($config->signer(), $config->signingKey())->toString();

    $this->get(route('realm.openid.end_session', [
        'realm' => $uid,
        'id_token_hint' => $hint,
        'post_logout_redirect_uri' => 'https://app.example.com/logged-out',
    ]))->assertOk()->assertDontSee('app.example.com/logged-out');
    $this->assertAuthenticated();
});
