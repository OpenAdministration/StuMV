<?php

use App\Http\Middleware\EnsureOidcClientMatchesRealm;
use App\Ldap\Community;
use App\Models\PassportClient;
use App\Models\ProfilePicture;
use App\Models\User;
use App\Support\Auth\OidcLogoutNotifier;
use Defuse\Crypto\Crypto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use Laravel\Passport\RefreshToken;
use Laravel\Passport\Token;
use Lcobucci\JWT\Configuration;
use Lcobucci\JWT\Signer\Key\InMemory;
use Lcobucci\JWT\Signer\Rsa\Sha256;
use Tests\Support\TestLdap;

/**
 * Passport::actingAs() builds a transient AccessToken with no
 * oauth_access_token_id, so UserInfoController's `$request->user()->token()->scopes`
 * can't fall through to a real Token row and resolves to null - only an issue
 * for this faked-token testing shortcut, not real requests (whose bearer
 * token does carry a real access_token_id). This helper simulates a real,
 * DB-backed token instead, exercising the same path a genuine request takes.
 */
function actingWithRealAccessToken(User $user, string $communityUid, array $scopes): void
{
    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('Test SSO Client', ['https://example.test/callback']);
    $client->forceFill(['community_uid' => $communityUid])->save();

    $token = Token::create([
        'id' => Str::random(80),
        'user_id' => $user->id,
        'client_id' => $client->id,
        'scopes' => $scopes,
        'revoked' => false,
        'expires_at' => now()->addHour(),
    ]);

    // signed like Passport's own access tokens, so the bearer middleware validates it for real
    $config = Configuration::forAsymmetricSigner(new Sha256, InMemory::file(Passport::keyPath('oauth-private.key')), InMemory::file(Passport::keyPath('oauth-public.key')));
    $now = new DateTimeImmutable('@'.time());
    $jwt = $config->builder()
        ->identifiedBy($token->id)
        ->permittedFor($client->id)
        ->relatedTo((string) $user->id)
        ->issuedAt($now)
        ->canOnlyBeUsedAfter($now)
        ->expiresAt($now->modify('+1 hour'))
        ->withClaim('scopes', $scopes)
        ->getToken($config->signer(), $config->signingKey())
        ->toString();

    test()->withToken($jwt);
}

/**
 * jeremy379/laravel-openid-connect adds these on top of the existing Passport
 * setup - App\Entities\IdentityEntity supplies the claims (from the local
 * user row plus LDAP),
 * and the package's ClaimExtractor filters them down to what the token's
 * granted scopes permit. Every endpoint is realm-prefixed now (OIDC clients
 * are bound to the realm they were registered under).
 */
uses(RefreshDatabase::class);

test('the discovery document advertises the openid scopes and realm-prefixed endpoints', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();

    $this->getJson("/$uid/.well-known/openid-configuration")
        ->assertOk()
        ->assertJsonFragment(['scopes_supported' => ['openid', 'profile', 'email', 'phone', 'address', 'groups']])
        ->assertJsonStructure(['issuer', 'authorization_endpoint', 'token_endpoint', 'userinfo_endpoint', 'jwks_uri', 'end_session_endpoint', 'introspection_endpoint'])
        ->assertJsonFragment(['authorization_endpoint' => route('realm.passport.authorizations.authorize', ['realm' => $uid])])
        ->assertJsonFragment(['token_endpoint' => route('realm.passport.token', ['realm' => $uid])])
        ->assertJsonFragment(['userinfo_endpoint' => route('realm.openid.userinfo', ['realm' => $uid])])
        ->assertJsonFragment(['jwks_uri' => route('realm.openid.jwks', ['realm' => $uid])])
        ->assertJsonFragment(['end_session_endpoint' => route('realm.openid.end_session', ['realm' => $uid])])
        ->assertJsonFragment(['introspection_endpoint' => route('realm.openid.introspection', ['realm' => $uid])])
        ->assertJsonFragment(['backchannel_logout_supported' => true])
        ->assertJsonFragment(['backchannel_logout_session_supported' => true])
        // client_secret_basic is deliberately not advertised - relies on
        // whatever's in front of PHP actually forwarding the Authorization
        // header, which is an easy, silent misconfiguration (see
        // RealmDiscoveryController's doc comment on this field). A
        // conformant client picks client_secret_post instead, which League
        // OAuth2 Server's AbstractGrant::getClientCredentials() already
        // reads from the request body regardless.
        ->assertJsonFragment(['token_endpoint_auth_methods_supported' => ['client_secret_post', 'none']])
        ->assertJsonFragment(['introspection_endpoint_auth_methods_supported' => ['client_secret_post']])
        // the spec default for request_uri_parameter_supported is true
        ->assertJsonFragment(['request_uri_parameter_supported' => false])
        ->assertJsonPath('claims_supported', fn (array $claims): bool => in_array('sub', $claims, true) && in_array('email_verified', $claims, true));
});

test('the global discovery/jwks endpoints no longer resolve', function (): void {
    $this->getJson('/.well-known/openid-configuration')->assertNotFound();
    $this->getJson('/oauth/jwks')->assertNotFound();
});

test('the jwks endpoint exposes the signing key', function (): void {
    $community = newCommunity();

    $response = $this->getJson('/'.$community->getShortCode().'/oauth/jwks')
        ->assertOk()
        ->assertJsonStructure(['keys' => [['kty', 'use', 'alg', 'n', 'e', 'kid']]]);

    // A relying party's JWT/JWKS library can require an exact 'kid' match to
    // select a signing key at all (e.g. Nextcloud user_oidc, built on
    // web-token/jwt-framework) - config('openid.token_headers.kid') has to
    // actually be set for OpenIDConnect\Laravel\JwksController to publish
    // one here, matching what id_tokens/logout_tokens are stamped with.
    expect($response->json('keys.0.kid'))->toBe(config('openid.token_headers.kid'))
        ->and($response->json('keys.0.kid'))->not->toBeEmpty();
});

test('the userinfo endpoint returns claims filtered by the granted scopes', function (): void {
    $community = newCommunity();
    $user = TestLdap::member($community);
    $user->ldap()->fill([
        'givenName' => 'Jane',
        'sn' => 'Doe',
        'telephoneNumber' => '+49 123 456',
    ])->save();

    actingWithRealAccessToken($user, $community->getShortCode(), ['openid', 'email']);

    $this->getJson('/'.$community->getShortCode().'/oauth/userinfo')
        ->assertOk()
        ->assertJson([
            'sub' => (string) $user->uid,
            'email' => $user->email,
        ])
        ->assertJsonMissing(['given_name' => 'Jane'])
        ->assertJsonMissing(['phone_number' => '+49 123 456']);
});

test('a token issued under one realm is rejected at another realm\'s userinfo endpoint', function (): void {
    // Regression: every access token is signed with the same server-wide
    // key regardless of realm, so 'auth:api' alone (which only checks the
    // token's own signature/expiry/revocation) isn't enough - the token's
    // owning client must also be checked against the {realm} in the URL.
    $community = newCommunity();
    $otherCommunity = newCommunity();
    $user = TestLdap::member($community);

    actingWithRealAccessToken($user, $community->getShortCode(), ['openid', 'email']);

    $this->getJson('/'.$otherCommunity->getShortCode().'/oauth/userinfo')
        ->assertUnauthorized()
        ->assertHeader('WWW-Authenticate', 'Bearer error="invalid_token"');
});

test('userinfo also answers POST, with the token in the header or the form body', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $user = TestLdap::member($community);
    actingWithRealAccessToken($user, $uid, ['openid']);

    $this->post('/'.$uid.'/oauth/userinfo')->assertOk()->assertJson(['sub' => (string) $user->uid]);

    $jwt = (string) str((string) $this->defaultHeaders['Authorization'])->after('Bearer ');
    $this->withHeaders(['Authorization' => ''])
        ->post('/'.$uid.'/oauth/userinfo', ['access_token' => $jwt])
        ->assertOk()
        ->assertJson(['sub' => (string) $user->uid]);
});

test('userinfo errors follow RFC 6750 instead of redirecting to the login page', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();

    $this->get('/'.$uid.'/oauth/userinfo')
        ->assertUnauthorized()
        ->assertHeader('WWW-Authenticate', 'Bearer');

    $this->withToken('not-a-token')->get('/'.$uid.'/oauth/userinfo')
        ->assertUnauthorized()
        ->assertHeader('WWW-Authenticate', 'Bearer error="invalid_token"')
        ->assertJson(['error' => 'invalid_token']);
});

test('userinfo refuses a token without the openid scope', function (): void {
    $community = newCommunity();
    $user = TestLdap::member($community);
    actingWithRealAccessToken($user, $community->getShortCode(), ['email']);

    $this->get('/'.$community->getShortCode().'/oauth/userinfo')
        ->assertForbidden()
        ->assertHeader('WWW-Authenticate', 'Bearer error="insufficient_scope"');
});

test('granting the profile and phone scopes includes their claims', function (): void {
    $community = newCommunity();
    $user = TestLdap::member($community);
    $user->ldap()->fill([
        'givenName' => 'Jane',
        'sn' => 'Doe',
        'telephoneNumber' => '+49 123 456',
    ])->save();

    actingWithRealAccessToken($user, $community->getShortCode(), ['openid', 'profile', 'phone']);

    $this->getJson('/'.$community->getShortCode().'/oauth/userinfo')
        ->assertOk()
        ->assertJson([
            'given_name' => 'Jane',
            'family_name' => 'Doe',
            'phone_number' => '+49 123 456',
        ])
        ->assertJsonMissing(['email' => $user->email]);
});

test('granting the phone scope alone includes the phone_number claim', function (): void {
    $community = newCommunity();
    $user = TestLdap::member($community);
    $user->ldap()->fill([
        'telephoneNumber' => '+49 123 456',
    ])->save();

    actingWithRealAccessToken($user, $community->getShortCode(), ['openid', 'phone']);

    $this->getJson('/'.$community->getShortCode().'/oauth/userinfo')
        ->assertOk()
        ->assertJson(['phone_number' => '+49 123 456'])
        ->assertJsonMissing(['email' => $user->email]);
});

test('granting the address scope includes the address claim', function (): void {
    $community = newCommunity();
    $user = TestLdap::member($community);
    $user->ldap()->fill([
        'street' => 'Hauptstraße 1',
        'postalCode' => '98693',
        'l' => 'Ilmenau',
    ])->save();

    actingWithRealAccessToken($user, $community->getShortCode(), ['openid', 'address']);

    $this->getJson('/'.$community->getShortCode().'/oauth/userinfo')
        ->assertOk()
        ->assertJson([
            'address' => [
                'street_address' => 'Hauptstraße 1',
                'postal_code' => '98693',
                'locality' => 'Ilmenau',
            ],
        ])
        ->assertJsonMissing(['email' => $user->email]);
});

test('claims without a value are left out instead of being null', function (): void {
    $community = newCommunity();
    $user = TestLdap::member($community);
    actingWithRealAccessToken($user, $community->getShortCode(), ['openid', 'profile', 'phone', 'address']);

    $this->getJson('/'.$community->getShortCode().'/oauth/userinfo')
        ->assertOk()
        ->assertJsonMissingPath('phone_number')
        ->assertJsonMissingPath('address')
        ->assertJsonMissingPath('picture');
});

test('the address claim is omitted without the address scope', function (): void {
    $community = newCommunity();
    $user = TestLdap::member($community);
    $user->ldap()->fill([
        'street' => 'Hauptstraße 1',
        'postalCode' => '98693',
        'l' => 'Ilmenau',
    ])->save();

    actingWithRealAccessToken($user, $community->getShortCode(), ['openid', 'email']);

    $this->getJson('/'.$community->getShortCode().'/oauth/userinfo')
        ->assertOk()
        ->assertJsonMissingPath('address');
});

test('granting the groups scope includes the groups claim', function (): void {
    $community = newCommunity();
    $user = TestLdap::member($community);
    $group = TestLdap::makeGroup($community, 'finance');
    TestLdap::attach($group, $user->ldap());

    actingWithRealAccessToken($user, $community->getShortCode(), ['openid', 'groups']);

    $this->getJson('/'.$community->getShortCode().'/oauth/userinfo')
        ->assertOk()
        ->assertJson(['groups' => ['finance']]);
});

test('the picture claim only uses the profile picture of the account\'s own realm', function (): void {
    $community = newCommunity();
    $user = TestLdap::member($community);
    ProfilePicture::create(['user' => $user->username, 'realm' => newCommunity()->getShortCode(), 'file_id' => 'other-realm']);

    actingWithRealAccessToken($user, $community->getShortCode(), ['openid', 'profile']);

    $this->getJson('/'.$community->getShortCode().'/oauth/userinfo')
        ->assertOk()
        ->assertJsonMissingPath('picture');

    ProfilePicture::create(['user' => $user->username, 'realm' => $community->getShortCode(), 'file_id' => 'own-realm']);

    $this->getJson('/'.$community->getShortCode().'/oauth/userinfo')
        ->assertOk()
        ->assertJson(['picture' => asset('storage/avatars/own-realm.webp')]);
});

test('the groups claim is omitted without the groups scope', function (): void {
    $community = newCommunity();
    $user = TestLdap::member($community);
    $group = TestLdap::makeGroup($community, 'finance');
    TestLdap::attach($group, $user->ldap());

    actingWithRealAccessToken($user, $community->getShortCode(), ['openid', 'email']);

    $this->getJson('/'.$community->getShortCode().'/oauth/userinfo')
        ->assertOk()
        ->assertJsonMissingPath('groups');
});

test('authorizing against a client bound to a different realm is rejected', function (): void {
    $community = newCommunity();
    $otherCommunity = newCommunity();
    $user = TestLdap::member($community);
    $this->actingAs($user);

    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('Other Realm SSO App', ['https://example.test/callback']);
    $client->forceFill(['community_uid' => $otherCommunity->getShortCode()])->save();

    $this->get(route('realm.passport.authorizations.authorize', [
        'realm' => $community->getShortCode(),
        'client_id' => $client->id,
        'redirect_uri' => 'https://example.test/callback',
        'response_type' => 'code',
        'scope' => 'openid',
    ]))->assertForbidden();
});

test('a client_id smuggled in a JSON body does not bypass the realm binding on authorize', function (): void {
    $community = newCommunity();
    $otherCommunity = newCommunity();
    $this->actingAs(TestLdap::member($community));

    $ownClient = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('Own App', ['https://own.example.test/callback']);
    $ownClient->forceFill(['community_uid' => $community->getShortCode()])->save();
    $foreignClient = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('Foreign App', ['https://example.test/callback']);
    $foreignClient->forceFill(['community_uid' => $otherCommunity->getShortCode(), 'requires_consent' => false])->save();

    $uri = route('realm.passport.authorizations.authorize', [
        'realm' => $community->getShortCode(),
        'client_id' => $foreignClient->id,
        'redirect_uri' => 'https://example.test/callback',
        'response_type' => 'code',
        'scope' => 'openid',
    ]);

    $this->call('GET', $uri, [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['client_id' => $ownClient->id]))
        ->assertForbidden();
});

test('the client repository refuses a client of another realm even without the realm middleware', function (): void {
    $community = newCommunity();
    $otherCommunity = newCommunity();
    $this->actingAs(TestLdap::member($community));

    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('Foreign App', ['https://example.test/callback']);
    $client->forceFill(['community_uid' => $otherCommunity->getShortCode(), 'requires_consent' => false])->save();

    $this->withoutMiddleware(EnsureOidcClientMatchesRealm::class)
        ->get(route('realm.passport.authorizations.authorize', [
            'realm' => $community->getShortCode(),
            'client_id' => $client->id,
            'redirect_uri' => 'https://example.test/callback',
            'response_type' => 'code',
            'scope' => 'openid',
        ]))
        ->assertUnauthorized();
});

test('an account with an unverified email is sent to verify it before authorizing', function (): void {
    $community = newCommunity();
    $user = TestLdap::member($community);
    $user->forceFill(['email_verified_at' => null])->save();
    $this->actingAs($user);

    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('SSO App', ['https://example.test/callback']);
    $client->forceFill(['community_uid' => $community->getShortCode(), 'requires_consent' => false])->save();

    $this->get(route('realm.passport.authorizations.authorize', [
        'realm' => $community->getShortCode(),
        'client_id' => $client->id,
        'redirect_uri' => 'https://example.test/callback',
        'response_type' => 'code',
        'scope' => 'openid',
    ]))->assertRedirect(route('verification.notice', ['realm' => $community->getShortCode()]));
});

test('an account of another realm has to sign in again before authorizing', function (bool $superadmin): void {
    $community = newCommunity();
    $user = $superadmin ? TestLdap::superAdmin() : TestLdap::member(newCommunity());
    $this->actingAs($user);

    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('SSO App', ['https://example.test/callback']);
    $client->forceFill(['community_uid' => $community->getShortCode(), 'requires_consent' => false])->save();

    $this->get(route('realm.passport.authorizations.authorize', [
        'realm' => $community->getShortCode(),
        'client_id' => $client->id,
        'redirect_uri' => 'https://example.test/callback',
        'response_type' => 'code',
        'scope' => 'openid',
    ]))->assertRedirect(Community::loginUrlFor($community->getShortCode()));

    $this->assertGuest();
})->with(['member' => false, 'superadmin' => true]);

test('a client configured to skip consent completes the code flow without a prompt', function (): void {
    // requires_consent defaults to true (see the next test for that default
    // path) - this client explicitly opts out via
    // App\Models\PassportClient::skipsAuthorization(), so authorize redirects
    // straight back to the client with a code instead of showing the
    // consent screen.
    $community = newCommunity();
    $uid = $community->getShortCode();
    $user = TestLdap::member($community);
    $this->actingAs($user);

    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('Test SSO Client', ['https://example.test/callback']);
    $client->forceFill(['community_uid' => $uid, 'requires_consent' => false])->save();

    $response = $this->get(route('realm.passport.authorizations.authorize', [
        'realm' => $uid,
        'client_id' => $client->id,
        'redirect_uri' => 'https://example.test/callback',
        'response_type' => 'code',
        'scope' => 'openid',
    ]));

    $response->assertRedirect();
    expect($response->headers->get('Location'))->toStartWith('https://example.test/callback?code=');
});

test('a superadmin signs in to a client of the admin realm', function (): void {
    $user = TestLdap::superAdmin();
    $group = TestLdap::makeGroup(Community::findOrFailByUid('admin'));
    TestLdap::attach($group, $user->ldap());
    $this->actingAs($user);

    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('Admin Tool', ['https://example.test/callback']);
    $client->forceFill(['community_uid' => 'admin', 'scopes' => ['openid', 'groups'], 'requires_consent' => false])->save();

    $authorize = $this->get(route('realm.passport.authorizations.authorize', [
        'realm' => 'admin',
        'client_id' => $client->id,
        'redirect_uri' => 'https://example.test/callback',
        'response_type' => 'code',
        'scope' => 'openid groups',
    ]));
    parse_str((string) parse_url((string) $authorize->headers->get('Location'), PHP_URL_QUERY), $query);

    $token = $this->post(route('realm.passport.token', ['realm' => 'admin']), [
        'grant_type' => 'authorization_code',
        'client_id' => $client->id,
        'client_secret' => $client->plainSecret,
        'redirect_uri' => 'https://example.test/callback',
        'code' => $query['code'],
    ])->assertOk();

    $this->withToken($token->json('access_token'))->getJson('/admin/oauth/userinfo')
        ->assertOk()
        ->assertExactJson(['sub' => (string) $user->uid, 'groups' => [$group->getFirstAttribute('cn')]]);
});

test('the id_token\'s iss claim matches the discovery document\'s issuer exactly', function (): void {
    // Regression: App\Ldap\Community::issuerFor() is the single source of
    // truth for this across RealmDiscoveryController, IdTokenResponse and
    // BackChannelLogoutTokenBuilder - it used to just be the base package's
    // generic, non-realm-aware IssuedByGetter (scheme+host, no realm path
    // suffix, and not forced to https). A spec-compliant relying party (e.g.
    // Nextcloud's user_oidc) that validates iss against the discovery
    // document rejects the token outright on any mismatch, with nothing
    // logged on this end since nothing here ever throws.
    $community = newCommunity();
    $uid = $community->getShortCode();
    $user = TestLdap::member($community);
    $this->actingAs($user);

    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('Issuer Test Client', ['https://example.test/callback']);
    $client->forceFill(['community_uid' => $uid, 'requires_consent' => false])->save();

    $authorize = $this->get(route('realm.passport.authorizations.authorize', [
        'realm' => $uid,
        'client_id' => $client->id,
        'redirect_uri' => 'https://example.test/callback',
        'response_type' => 'code',
        'scope' => 'openid',
    ]));

    parse_str(parse_url((string) $authorize->headers->get('Location'), PHP_URL_QUERY), $query);

    $token = $this->post(route('realm.passport.token', ['realm' => $uid]), [
        'grant_type' => 'authorization_code',
        'client_id' => $client->id,
        'client_secret' => $client->plainSecret,
        'redirect_uri' => 'https://example.test/callback',
        'code' => $query['code'],
    ]);

    [, $payload] = explode('.', (string) $token->json('id_token'));
    $claims = json_decode(base64_decode(strtr($payload, '-_', '+/')), true);

    $discovery = $this->getJson("/$uid/.well-known/openid-configuration")->json();

    expect($claims['iss'])->toBe($discovery['issuer']);
});

test('the id_token\'s sub claim is the LDAP entryUUID, and matches the userinfo endpoint', function (): void {
    // Regression: sub must identify the physical LDAP entry (App\Models\User::$uid,
    // see App\Entities\IdentityEntity::setIdentifier()), not the local
    // user.id primary key, and both the id_token and /oauth/userinfo (App\Http\Controllers\Oidc\UserInfoController)
    // must agree on it.
    $community = newCommunity();
    $uid = $community->getShortCode();
    $user = TestLdap::member($community);
    $this->actingAs($user);

    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('Sub Test Client', ['https://example.test/callback']);
    $client->forceFill(['community_uid' => $uid, 'requires_consent' => false])->save();

    $authorize = $this->get(route('realm.passport.authorizations.authorize', [
        'realm' => $uid,
        'client_id' => $client->id,
        'redirect_uri' => 'https://example.test/callback',
        'response_type' => 'code',
        'scope' => 'openid',
    ]));

    parse_str(parse_url((string) $authorize->headers->get('Location'), PHP_URL_QUERY), $query);

    $token = $this->post(route('realm.passport.token', ['realm' => $uid]), [
        'grant_type' => 'authorization_code',
        'client_id' => $client->id,
        'client_secret' => $client->plainSecret,
        'redirect_uri' => 'https://example.test/callback',
        'code' => $query['code'],
    ]);

    [, $payload] = explode('.', (string) $token->json('id_token'));
    $claims = json_decode(base64_decode(strtr($payload, '-_', '+/')), true);

    $userinfo = $this->getJson("/$uid/oauth/userinfo", [
        'Authorization' => 'Bearer '.$token->json('access_token'),
    ])->json();

    expect($claims['sub'])->toBe((string) $user->uid)
        ->and($userinfo['sub'])->toBe((string) $user->uid);
});

test('the id_token\'s iat/exp claims are whole-second integers, not fractional-second floats', function (): void {
    // Regression: config('openid.use_microseconds') used to be true, which
    // made App\Services\Oidc\IdTokenResponse::getBuilder() stamp iat/exp
    // from a fractional-second DateTimeImmutable - lcobucci/jwt's default
    // ChainedFormatter (Encoding\MicrosecondBasedDateConversion) then
    // serializes that as a JSON float (e.g. 1737990000.123456) instead of a
    // plain integer, which some relying-party JWT libraries (e.g.
    // jumbojett/openid-connect-php) fail to validate at all.
    $community = newCommunity();
    $uid = $community->getShortCode();
    $user = TestLdap::member($community);
    $this->actingAs($user);

    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('Timestamp Test Client', ['https://example.test/callback']);
    $client->forceFill(['community_uid' => $uid, 'requires_consent' => false])->save();

    $authorize = $this->get(route('realm.passport.authorizations.authorize', [
        'realm' => $uid,
        'client_id' => $client->id,
        'redirect_uri' => 'https://example.test/callback',
        'response_type' => 'code',
        'scope' => 'openid',
    ]));

    parse_str(parse_url((string) $authorize->headers->get('Location'), PHP_URL_QUERY), $query);

    $token = $this->post(route('realm.passport.token', ['realm' => $uid]), [
        'grant_type' => 'authorization_code',
        'client_id' => $client->id,
        'client_secret' => $client->plainSecret,
        'redirect_uri' => 'https://example.test/callback',
        'code' => $query['code'],
    ]);

    [, $payload] = explode('.', (string) $token->json('id_token'));
    $claims = json_decode(base64_decode(strtr($payload, '-_', '+/')), true);

    expect($claims['iat'])->toBeInt()
        ->and($claims['exp'])->toBeInt();
});

test('a client left at its default configuration shows the consent prompt, and approving it completes the code flow', function (): void {
    // requires_consent defaults to true - every client shows the consent
    // screen (resources/views/auth/oauth/authorize.blade.php, registered via
    // Passport::authorizationView()) unless explicitly opted out, as in the
    // previous test.
    $community = newCommunity();
    $uid = $community->getShortCode();
    $user = TestLdap::member($community);
    $this->actingAs($user);

    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('Consent Required Client', ['https://example.test/callback']);
    $client->forceFill(['community_uid' => $uid])->save();

    $response = $this->get(route('realm.passport.authorizations.authorize', [
        'realm' => $uid,
        'client_id' => $client->id,
        'redirect_uri' => 'https://example.test/callback',
        'response_type' => 'code',
        'scope' => 'openid',
    ]));

    $response->assertOk()->assertSee($client->name);

    $approve = $this->post(route('realm.passport.authorizations.approve', ['realm' => $uid]), [
        'auth_token' => session('authToken'),
    ]);

    $approve->assertRedirect();
    expect($approve->headers->get('Location'))->toStartWith('https://example.test/callback?code=');
});

test('the nonce survives the consent screen and ends up in the id_token, even though the approve POST never carries it', function (): void {
    // Regression: OpenIDConnect\Grant\AuthCodeGrant (vendor) only manages to
    // patch `nonce` into the auth code when completeAuthorizationRequest()
    // runs during the *original* GET .../authorize request (still carrying
    // ?nonce=...). Whenever consent is shown first (as here - requires_consent
    // defaults to true), that call instead happens during the later POST to
    // .../approve, whose body is only auth_token + CSRF
    // (resources/views/auth/oauth/authorize.blade.php) - with no fix, the
    // vendor's own check silently finds nothing and the id_token ends up
    // with no `nonce` claim at all, no error anywhere. See
    // App\Http\Middleware\StashOidcNonce + App\Services\Oidc\CustomAuthCodeGrant.
    $community = newCommunity();
    $uid = $community->getShortCode();
    $user = TestLdap::member($community);
    $this->actingAs($user);

    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('Nonce Test Client', ['https://example.test/callback']);
    $client->forceFill(['community_uid' => $uid])->save();

    $response = $this->get(route('realm.passport.authorizations.authorize', [
        'realm' => $uid,
        'client_id' => $client->id,
        'redirect_uri' => 'https://example.test/callback',
        'response_type' => 'code',
        'scope' => 'openid',
        'nonce' => 'expected-nonce-value',
    ]));

    $response->assertOk();

    $approve = $this->post(route('realm.passport.authorizations.approve', ['realm' => $uid]), [
        'auth_token' => session('authToken'),
    ]);

    $approve->assertRedirect();
    parse_str(parse_url((string) $approve->headers->get('Location'), PHP_URL_QUERY), $query);

    $token = $this->post(route('realm.passport.token', ['realm' => $uid]), [
        'grant_type' => 'authorization_code',
        'client_id' => $client->id,
        'client_secret' => $client->plainSecret,
        'redirect_uri' => 'https://example.test/callback',
        'code' => $query['code'],
    ]);

    [, $payload] = explode('.', (string) $token->json('id_token'));
    $claims = json_decode(base64_decode(strtr($payload, '-_', '+/')), true);

    expect($claims['nonce'])->toBe('expected-nonce-value');
});

test('a stale nonce from an earlier authorization does not leak into a later one that sends none', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $user = TestLdap::member($community);
    $this->actingAs($user);

    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('Nonce Leak Client', ['https://example.test/callback']);
    $client->forceFill(['community_uid' => $uid, 'requires_consent' => false])->save();

    // First authorization stashes a nonce into session (consent skipped, so
    // it's consumed immediately and would already be gone - but this also
    // covers a client that abandons the flow after the redirect).
    $this->get(route('realm.passport.authorizations.authorize', [
        'realm' => $uid,
        'client_id' => $client->id,
        'redirect_uri' => 'https://example.test/callback',
        'response_type' => 'code',
        'scope' => 'openid',
        'nonce' => 'first-flows-nonce',
    ]));

    // Second, unrelated authorization sends no nonce at all.
    $authorize = $this->get(route('realm.passport.authorizations.authorize', [
        'realm' => $uid,
        'client_id' => $client->id,
        'redirect_uri' => 'https://example.test/callback',
        'response_type' => 'code',
        'scope' => 'openid',
    ]));

    parse_str(parse_url((string) $authorize->headers->get('Location'), PHP_URL_QUERY), $query);

    $token = $this->post(route('realm.passport.token', ['realm' => $uid]), [
        'grant_type' => 'authorization_code',
        'client_id' => $client->id,
        'client_secret' => $client->plainSecret,
        'redirect_uri' => 'https://example.test/callback',
        'code' => $query['code'],
    ]);

    [, $payload] = explode('.', (string) $token->json('id_token'));
    $claims = json_decode(base64_decode(strtr($payload, '-_', '+/')), true);

    expect($claims)->not->toHaveKey('nonce');
});

test('the consent screen hides the openid scope itself but still shows other requested scopes', function (): void {
    // "openid" carries no user-facing permission on its own (it's the base
    // scope every request needs, not a claim grant) - showing it as its own
    // "permission" line was just noise.
    $community = newCommunity();
    $uid = $community->getShortCode();
    $user = TestLdap::member($community);
    $this->actingAs($user);

    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('Scope Display Client', ['https://example.test/callback']);
    $client->forceFill(['community_uid' => $uid])->save();

    $response = $this->get(route('realm.passport.authorizations.authorize', [
        'realm' => $uid,
        'client_id' => $client->id,
        'redirect_uri' => 'https://example.test/callback',
        'response_type' => 'code',
        'scope' => 'openid profile',
    ]));

    $response->assertOk()
        ->assertDontSee(__('auth.scope_openid'))
        ->assertSee(__('auth.scope_profile'));
});

test('the consent screen omits the permissions section entirely when only the openid scope is requested', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $user = TestLdap::member($community);
    $this->actingAs($user);

    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('Openid Only Client', ['https://example.test/callback']);
    $client->forceFill(['community_uid' => $uid])->save();

    $response = $this->get(route('realm.passport.authorizations.authorize', [
        'realm' => $uid,
        'client_id' => $client->id,
        'redirect_uri' => 'https://example.test/callback',
        'response_type' => 'code',
        'scope' => 'openid',
    ]));

    $response->assertOk()
        ->assertDontSee(__('auth.scope_openid'))
        ->assertDontSee(__('auth.authorize_permissions_notice'));
});

test('the consent screen shows the client\'s description, service provider and logo when set', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $user = TestLdap::member($community);
    $this->actingAs($user);

    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('Branded Client', ['https://example.test/callback']);
    $client->forceFill([
        'community_uid' => $uid,
        'description' => 'A tool for managing student union finances.',
        'service_provider' => 'Student Union of Example University',
        'logo_id' => 'test-logo.svg',
    ])->save();

    $response = $this->get(route('realm.passport.authorizations.authorize', [
        'realm' => $uid,
        'client_id' => $client->id,
        'redirect_uri' => 'https://example.test/callback',
        'response_type' => 'code',
        'scope' => 'openid',
    ]));

    $response->assertOk()
        ->assertSee($client->name)
        ->assertSee('A tool for managing student union finances.')
        ->assertSee('Student Union of Example University')
        ->assertSee('oidc-client-logos/test-logo.svg', escape: false);
});

test('the consent screen shows the client\'s imprint, terms of service and privacy policy links when set', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $user = TestLdap::member($community);
    $this->actingAs($user);

    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('Legal Links Client', ['https://example.test/callback']);
    $client->forceFill([
        'community_uid' => $uid,
        'imprint_url' => 'https://app.example.com/imprint',
        'terms_url' => 'https://app.example.com/terms',
        'privacy_policy_url' => 'https://app.example.com/privacy',
    ])->save();

    $response = $this->get(route('realm.passport.authorizations.authorize', [
        'realm' => $uid,
        'client_id' => $client->id,
        'redirect_uri' => 'https://example.test/callback',
        'response_type' => 'code',
        'scope' => 'openid',
    ]));

    $response->assertOk()
        ->assertSee('https://app.example.com/imprint', escape: false)
        ->assertSee('https://app.example.com/terms', escape: false)
        ->assertSee('https://app.example.com/privacy', escape: false)
        ->assertSee(__('oidc_clients.imprint_url'))
        ->assertSee(__('oidc_clients.terms_url'))
        ->assertSee(__('oidc_clients.privacy_policy_url'));
});

test('the consent screen omits the legal links block when none are set', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $user = TestLdap::member($community);
    $this->actingAs($user);

    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('No Legal Links Client', ['https://example.test/callback']);
    $client->forceFill(['community_uid' => $uid])->save();

    $response = $this->get(route('realm.passport.authorizations.authorize', [
        'realm' => $uid,
        'client_id' => $client->id,
        'redirect_uri' => 'https://example.test/callback',
        'response_type' => 'code',
        'scope' => 'openid',
    ]));

    $response->assertOk()
        ->assertDontSee(__('oidc_clients.imprint_url'))
        ->assertDontSee(__('oidc_clients.terms_url'))
        ->assertDontSee(__('oidc_clients.privacy_policy_url'));
});

test('the consent screen omits description, service provider and logo when not set', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $user = TestLdap::member($community);
    $this->actingAs($user);

    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('Plain Client', ['https://example.test/callback']);
    $client->forceFill(['community_uid' => $uid])->save();

    $response = $this->get(route('realm.passport.authorizations.authorize', [
        'realm' => $uid,
        'client_id' => $client->id,
        'redirect_uri' => 'https://example.test/callback',
        'response_type' => 'code',
        'scope' => 'openid',
    ]));

    $response->assertOk()
        ->assertSee($client->name)
        ->assertDontSee('oidc-client-logos', escape: false);
});

test('a user who already holds a granted token covering the requested scopes is not re-prompted', function (): void {
    // App\Models\PassportClient::skipsAuthorization() mirrors Passport's own
    // AuthorizationController::hasGrantedScopes() - EditOidcClient::save()
    // revokes a client's tokens as soon as its scopes actually change (see
    // EditOidcClientTest), so a non-revoked token is exactly the right
    // signal that this user's consent still stands.
    $community = newCommunity();
    $uid = $community->getShortCode();
    $user = TestLdap::member($community);
    $this->actingAs($user);

    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('Consent Required Client', ['https://example.test/callback']);
    $client->forceFill(['community_uid' => $uid])->save();

    Token::create([
        'id' => Str::random(80),
        'user_id' => $user->id,
        'client_id' => $client->id,
        'scopes' => ['openid'],
        'revoked' => false,
        'expires_at' => now()->addHour(),
    ]);

    $response = $this->get(route('realm.passport.authorizations.authorize', [
        'realm' => $uid,
        'client_id' => $client->id,
        'redirect_uri' => 'https://example.test/callback',
        'response_type' => 'code',
        'scope' => 'openid',
    ]));

    $response->assertRedirect();
    expect($response->headers->get('Location'))->toStartWith('https://example.test/callback?code=');
});

test('a user\'s consent is remembered even after their token has expired, as long as it was not revoked', function (): void {
    // Unlike Passport's own AuthorizationController::hasGrantedScopes()
    // (which only considers tokens still within their expiry window),
    // PassportClient::skipsAuthorization() deliberately ignores expires_at -
    // otherwise a user would be re-prompted every time their access token
    // merely expired, even though nothing about the grant itself changed.
    $community = newCommunity();
    $uid = $community->getShortCode();
    $user = TestLdap::member($community);
    $this->actingAs($user);

    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('Consent Required Client', ['https://example.test/callback']);
    $client->forceFill(['community_uid' => $uid])->save();

    Token::create([
        'id' => Str::random(80),
        'user_id' => $user->id,
        'client_id' => $client->id,
        'scopes' => ['openid'],
        'revoked' => false,
        'expires_at' => now()->subHour(),
    ]);

    $response = $this->get(route('realm.passport.authorizations.authorize', [
        'realm' => $uid,
        'client_id' => $client->id,
        'redirect_uri' => 'https://example.test/callback',
        'response_type' => 'code',
        'scope' => 'openid',
    ]));

    $response->assertRedirect();
    expect($response->headers->get('Location'))->toStartWith('https://example.test/callback?code=');
});

test('a broader scope request than previously granted still shows the prompt', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $user = TestLdap::member($community);
    $this->actingAs($user);

    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('Consent Required Client', ['https://example.test/callback']);
    $client->forceFill(['community_uid' => $uid, 'scopes' => ['openid', 'profile']])->save();

    Token::create([
        'id' => Str::random(80),
        'user_id' => $user->id,
        'client_id' => $client->id,
        'scopes' => ['openid'],
        'revoked' => false,
        'expires_at' => now()->addHour(),
    ]);

    $response = $this->get(route('realm.passport.authorizations.authorize', [
        'realm' => $uid,
        'client_id' => $client->id,
        'redirect_uri' => 'https://example.test/callback',
        'response_type' => 'code',
        'scope' => 'openid profile',
    ]));

    $response->assertOk()->assertSee($client->name);
});

test('the oauth consent view points its approve/deny forms at this realm\'s own routes', function (): void {
    // Rendered directly here via an ad-hoc route (rather than driving the
    // full authorize flow, covered by the previous test) specifically to pin
    // the approve/deny route names independent of the skip/consent branch,
    // with its {realm} route parameter bound the same way a real
    // {realm}/oauth/* request would - so render it through an ad-hoc real
    // route rather than hand-building a Request/Route pair (route model
    // binding is otherwise easy to get subtly wrong in a way that doesn't
    // match production).
    $community = newCommunity();
    $uid = $community->getShortCode();
    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('Consent View Client', ['https://example.test/callback']);

    Route::middleware('web')->get('{realm}/_test-render-oauth-consent', fn (Community $realm, Request $request) => view('auth.oauth.authorize', [
        'client' => $client,
        'scopes' => [],
        'request' => $request,
        'authToken' => 'test-token',
    ]));

    $html = $this->get("/$uid/_test-render-oauth-consent")->assertOk()->getContent();

    // If the view still referenced the old, now-removed global route names
    // (passport.authorizations.approve/deny), rendering it would already
    // have thrown a RouteNotFoundException above.
    expect($html)->toContain(route('realm.passport.authorizations.approve', ['realm' => $uid]))
        ->toContain(route('realm.passport.authorizations.deny', ['realm' => $uid]));
});

/**
 * Runs a real authorization_code grant through /oauth/authorize + /oauth/token,
 * so IntrospectionController's ResourceServer::validateAuthenticatedRequest()
 * call has a genuinely signed access_token JWT to verify - unlike
 * actingWithRealAccessToken() above (which fakes the guard's user directly
 * and never produces a real bearer token), this exercises the exact string a
 * real client would present to /oauth/introspect.
 *
 * @return array{0: PassportClient, 1: string}
 */
function issueRealAccessToken(Community $community, User $user, string $scope = 'openid'): array
{
    $uid = $community->getShortCode();
    test()->actingAs($user);

    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('Introspection Test Client', ['https://example.test/callback']);
    $client->forceFill(['community_uid' => $uid, 'requires_consent' => false])->save();

    $authorize = test()->get(route('realm.passport.authorizations.authorize', [
        'realm' => $uid,
        'client_id' => $client->id,
        'redirect_uri' => 'https://example.test/callback',
        'response_type' => 'code',
        'scope' => $scope,
    ]));

    parse_str(parse_url((string) $authorize->headers->get('Location'), PHP_URL_QUERY), $query);

    $token = test()->post(route('realm.passport.token', ['realm' => $uid]), [
        'grant_type' => 'authorization_code',
        'client_id' => $client->id,
        'client_secret' => $client->plainSecret,
        'redirect_uri' => 'https://example.test/callback',
        'code' => $query['code'],
    ]);

    return [$client, (string) $token->json('access_token')];
}

/**
 * Same as issueRealAccessToken(), but also returns the refresh_token - kept
 * separate rather than changing that function's return shape and having to
 * touch every existing caller.
 *
 * @return array{0: PassportClient, 1: string, 2: string}
 */
function issueRealAccessTokenWithRefreshToken(Community $community, User $user, string $scope = 'openid'): array
{
    $uid = $community->getShortCode();
    test()->actingAs($user);

    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('Revocation Test Client', ['https://example.test/callback']);
    $client->forceFill(['community_uid' => $uid, 'requires_consent' => false])->save();

    $authorize = test()->get(route('realm.passport.authorizations.authorize', [
        'realm' => $uid,
        'client_id' => $client->id,
        'redirect_uri' => 'https://example.test/callback',
        'response_type' => 'code',
        'scope' => $scope,
    ]));

    parse_str(parse_url((string) $authorize->headers->get('Location'), PHP_URL_QUERY), $query);

    $token = test()->post(route('realm.passport.token', ['realm' => $uid]), [
        'grant_type' => 'authorization_code',
        'client_id' => $client->id,
        'client_secret' => $client->plainSecret,
        'redirect_uri' => 'https://example.test/callback',
        'code' => $query['code'],
    ]);

    return [$client, (string) $token->json('access_token'), (string) $token->json('refresh_token')];
}

test('introspecting a valid access token returns active=true with the expected claims', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $user = TestLdap::member($community);
    [$client, $accessToken] = issueRealAccessToken($community, $user, 'openid profile');

    $response = $this->postJson(route('realm.openid.introspection', ['realm' => $uid]), [
        'client_id' => $client->id,
        'client_secret' => $client->plainSecret,
        'token' => $accessToken,
    ]);

    $response->assertOk()->assertJson([
        'active' => true,
        'client_id' => $client->id,
        'token_type' => 'Bearer',
    ]);

    expect($response->json('scope'))->toContain('openid')->toContain('profile')
        ->and($response->json('sub'))->toBe((string) $user->uid)
        ->and($response->json('exp'))->toBeInt()
        ->and($response->json('iat'))->toBeInt();
});

test('introspecting a revoked access token returns active=false', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $user = TestLdap::member($community);
    [$client, $accessToken] = issueRealAccessToken($community, $user);

    [, $payload] = explode('.', $accessToken);
    $claims = json_decode(base64_decode(strtr($payload, '-_', '+/')), true);
    Token::whereKey($claims['jti'])->update(['revoked' => true]);

    $this->postJson(route('realm.openid.introspection', ['realm' => $uid]), [
        'client_id' => $client->id,
        'client_secret' => $client->plainSecret,
        'token' => $accessToken,
    ])->assertOk()->assertJson(['active' => false]);
});

test('introspecting a malformed token returns active=false rather than erroring', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('Garbage Test Client', ['https://example.test/callback']);
    $client->forceFill(['community_uid' => $uid])->save();

    $this->postJson(route('realm.openid.introspection', ['realm' => $uid]), [
        'client_id' => $client->id,
        'client_secret' => $client->plainSecret,
        'token' => 'not-a-real-token',
    ])->assertOk()->assertJson(['active' => false]);
});

test('introspection requires a token parameter', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('No Token Test Client', ['https://example.test/callback']);
    $client->forceFill(['community_uid' => $uid])->save();

    $this->postJson(route('realm.openid.introspection', ['realm' => $uid]), [
        'client_id' => $client->id,
        'client_secret' => $client->plainSecret,
    ])->assertStatus(400)->assertJson(['error' => 'invalid_request']);
});

test('introspection rejects a wrong client_secret', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $user = TestLdap::member($community);
    [$client, $accessToken] = issueRealAccessToken($community, $user);

    $this->postJson(route('realm.openid.introspection', ['realm' => $uid]), [
        'client_id' => $client->id,
        'client_secret' => 'wrong-secret',
        'token' => $accessToken,
    ])->assertStatus(401)->assertJson(['error' => 'invalid_client']);
});

test('introspection rejects an unknown client_id', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();

    $this->postJson(route('realm.openid.introspection', ['realm' => $uid]), [
        'client_id' => (string) Str::uuid(),
        'client_secret' => 'whatever',
        'token' => 'irrelevant',
    ])->assertStatus(401)->assertJson(['error' => 'invalid_client']);
});

test('a client cannot introspect through a realm it is not bound to', function (): void {
    $community = newCommunity();
    $otherCommunity = newCommunity();
    $user = TestLdap::member($community);
    [$client, $accessToken] = issueRealAccessToken($community, $user);

    $this->postJson(route('realm.openid.introspection', ['realm' => $otherCommunity->getShortCode()]), [
        'client_id' => $client->id,
        'client_secret' => $client->plainSecret,
        'token' => $accessToken,
    ])->assertUnauthorized()->assertJson(['error' => 'invalid_client']);
});

test('the token endpoint answers an unknown client in RFC 6749 form, with a Basic challenge when Basic was tried', function (): void {
    $uid = newCommunity()->getShortCode();

    $this->post(route('realm.passport.token', ['realm' => $uid]), ['grant_type' => 'client_credentials', 'client_id' => (string) Str::uuid()])
        ->assertUnauthorized()
        ->assertExactJson(['error' => 'invalid_client'])
        ->assertHeaderMissing('WWW-Authenticate');

    $this->withHeaders(['Authorization' => 'Basic '.base64_encode(Str::uuid().':secret')])
        ->post(route('realm.passport.token', ['realm' => $uid]), ['grant_type' => 'client_credentials'])
        ->assertUnauthorized()
        ->assertHeader('WWW-Authenticate', 'Basic');
});

test('introspecting a token whose own client belongs to a different realm returns active=false', function (): void {
    // Regression: unlike the previous test (the *calling* client is bound to
    // the wrong realm, caught by EnsureOidcClientMatchesRealm before the
    // controller even runs), this is the *introspected token's* client
    // being wrong - the caller itself is perfectly legitimate for its own
    // realm. Every access token is signed with the same server-wide key
    // regardless of realm, so without an explicit check a legitimate realm B
    // client could learn that a realm A token is active, its scopes, its
    // user, etc.
    $community = newCommunity();
    $otherCommunity = newCommunity();
    $userInOtherRealm = TestLdap::member($otherCommunity);
    [, $tokenFromOtherRealm] = issueRealAccessToken($otherCommunity, $userInOtherRealm);

    $legitimateClient = resolve(ClientRepository::class)
        ->createAuthorizationCodeGrantClient('Legit Client In This Realm', ['https://example.test/callback']);
    $legitimateClient->forceFill(['community_uid' => $community->getShortCode()])->save();

    $this->postJson(route('realm.openid.introspection', ['realm' => $community->getShortCode()]), [
        'client_id' => $legitimateClient->id,
        'client_secret' => $legitimateClient->plainSecret,
        'token' => $tokenFromOtherRealm,
    ])->assertOk()->assertJson(['active' => false]);
});

test('a client cannot introspect a token issued to another client of the same realm', function (): void {
    $community = newCommunity();
    $user = TestLdap::member($community);
    [, $othersToken] = issueRealAccessToken($community, $user);

    $prying = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('Prying Client', ['https://example.test/callback']);
    $prying->forceFill(['community_uid' => $community->getShortCode()])->save();

    $this->postJson(route('realm.openid.introspection', ['realm' => $community->getShortCode()]), [
        'client_id' => $prying->id,
        'client_secret' => $prying->plainSecret,
        'token' => $othersToken,
    ])->assertOk()->assertExactJson(['active' => false]);
});

test('introspection is rate-limited per client_id', function (): void {
    $community = newCommunity();
    $user = TestLdap::member($community);
    [$client, $accessToken] = issueRealAccessToken($community, $user);

    $payload = [
        'client_id' => $client->id,
        'client_secret' => $client->plainSecret,
        'token' => $accessToken,
    ];

    for ($i = 0; $i < 60; $i++) {
        $this->postJson(route('realm.openid.introspection', ['realm' => $community->getShortCode()]), $payload)
            ->assertOk();
    }

    $this->postJson(route('realm.openid.introspection', ['realm' => $community->getShortCode()]), $payload)
        ->assertStatus(429);
});

test('the discovery document advertises the revocation endpoint', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();

    $this->getJson("/$uid/.well-known/openid-configuration")
        ->assertOk()
        ->assertJsonFragment(['revocation_endpoint' => route('realm.openid.revocation', ['realm' => $uid])])
        ->assertJsonFragment(['revocation_endpoint_auth_methods_supported' => ['client_secret_post']]);
});

test('revoking an access token makes it fail introspection immediately', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $user = TestLdap::member($community);
    [$client, $accessToken] = issueRealAccessToken($community, $user);

    $this->postJson(route('realm.openid.revocation', ['realm' => $uid]), [
        'client_id' => $client->id,
        'client_secret' => $client->plainSecret,
        'token' => $accessToken,
    ])->assertOk();

    $this->postJson(route('realm.openid.introspection', ['realm' => $uid]), [
        'client_id' => $client->id,
        'client_secret' => $client->plainSecret,
        'token' => $accessToken,
    ])->assertOk()->assertJson(['active' => false]);
});

test('revoking a refresh token also revokes its associated access token', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $user = TestLdap::member($community);
    [$client, $accessToken, $refreshToken] = issueRealAccessTokenWithRefreshToken($community, $user);

    $this->postJson(route('realm.openid.revocation', ['realm' => $uid]), [
        'client_id' => $client->id,
        'client_secret' => $client->plainSecret,
        'token' => $refreshToken,
        'token_type_hint' => 'refresh_token',
    ])->assertOk();

    $this->postJson(route('realm.openid.introspection', ['realm' => $uid]), [
        'client_id' => $client->id,
        'client_secret' => $client->plainSecret,
        'token' => $accessToken,
    ])->assertOk()->assertJson(['active' => false]);

    // The refresh token itself must also be dead, not just the access token.
    $this->post(route('realm.passport.token', ['realm' => $uid]), [
        'grant_type' => 'refresh_token',
        'client_id' => $client->id,
        'client_secret' => $client->plainSecret,
        'refresh_token' => $refreshToken,
    ])->assertStatus(400); // League OAuth2 Server's invalid_grant, not 401
});

test('revocation ignores a missing token_type_hint and still finds the right token type', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $user = TestLdap::member($community);
    [$client, , $refreshToken] = issueRealAccessTokenWithRefreshToken($community, $user);

    // No token_type_hint at all, and the token is a refresh token, not an
    // access token - RFC 7009 §2.1 requires the server to still try the
    // other type rather than giving up.
    $this->postJson(route('realm.openid.revocation', ['realm' => $uid]), [
        'client_id' => $client->id,
        'client_secret' => $client->plainSecret,
        'token' => $refreshToken,
    ])->assertOk();

    $this->post(route('realm.passport.token', ['realm' => $uid]), [
        'grant_type' => 'refresh_token',
        'client_id' => $client->id,
        'client_secret' => $client->plainSecret,
        'refresh_token' => $refreshToken,
    ])->assertStatus(400); // League OAuth2 Server's invalid_grant, not 401
});

test('revoking a token that belongs to a different client still returns 200, per RFC 7009', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $user = TestLdap::member($community);
    [$ownClient, $accessToken] = issueRealAccessToken($community, $user);

    $otherClient = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('Other Client', ['https://example.test/callback']);
    $otherClient->forceFill(['community_uid' => $uid])->save();

    // Must not leak whether the token exists/belongs to someone else - the
    // response is identical either way, and (checked below) the token is
    // actually untouched: RevocationController::revokeAccessToken() checks
    // ownership and silently no-ops instead of revoking it.
    $this->postJson(route('realm.openid.revocation', ['realm' => $uid]), [
        'client_id' => $otherClient->id,
        'client_secret' => $otherClient->plainSecret,
        'token' => $accessToken,
    ])->assertOk();

    // still active for its own client proves the revoke call above was a no-op
    $this->postJson(route('realm.openid.introspection', ['realm' => $uid]), [
        'client_id' => $ownClient->id,
        'client_secret' => $ownClient->plainSecret,
        'token' => $accessToken,
    ])->assertOk()->assertJson(['active' => true]);
});

test('revoking an unknown/garbage token still returns 200, per RFC 7009', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('Garbage Revoke Client', ['https://example.test/callback']);
    $client->forceFill(['community_uid' => $uid])->save();

    $this->postJson(route('realm.openid.revocation', ['realm' => $uid]), [
        'client_id' => $client->id,
        'client_secret' => $client->plainSecret,
        'token' => 'garbage-token-value',
    ])->assertOk();
});

test('revocation requires a token parameter', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('No Token Revoke Client', ['https://example.test/callback']);
    $client->forceFill(['community_uid' => $uid])->save();

    $this->postJson(route('realm.openid.revocation', ['realm' => $uid]), [
        'client_id' => $client->id,
        'client_secret' => $client->plainSecret,
    ])->assertStatus(400)->assertJson(['error' => 'invalid_request']);
});

test('revocation rejects a wrong client_secret', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $user = TestLdap::member($community);
    [$client, $accessToken] = issueRealAccessToken($community, $user);

    $this->postJson(route('realm.openid.revocation', ['realm' => $uid]), [
        'client_id' => $client->id,
        'client_secret' => 'wrong-secret',
        'token' => $accessToken,
    ])->assertStatus(401)->assertJson(['error' => 'invalid_client']);
});

test('access tokens expire in about one hour, not Passport\'s one-year default', function (): void {
    $community = newCommunity();
    $user = TestLdap::member($community);
    [, $accessToken] = issueRealAccessToken($community, $user);

    [, $payload] = explode('.', $accessToken);
    $claims = json_decode(base64_decode(strtr($payload, '-_', '+/')), true);

    expect($claims['exp'] - $claims['iat'])->toBeGreaterThan(3500)->toBeLessThan(3700);
});

test('refresh tokens expire in about 30 days, not Passport\'s one-year default', function (): void {
    $community = newCommunity();
    $user = TestLdap::member($community);
    [, , $refreshToken] = issueRealAccessTokenWithRefreshToken($community, $user);

    $payload = json_decode(
        Crypto::decryptWithPassword($refreshToken, Passport::tokenEncryptionKey(resolve('encrypter'))),
        true
    );

    expect($payload['expire_time'] - time())->toBeGreaterThan(29 * 86400)->toBeLessThan(31 * 86400);
});

test('replaying an already-rotated refresh token revokes every token for that user/client', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $user = TestLdap::member($community);
    [$client, , $firstRefreshToken] = issueRealAccessTokenWithRefreshToken($community, $user);

    // Legit rotation: redeem the refresh token once, exactly as a real
    // client would on its own schedule.
    $rotated = $this->post(route('realm.passport.token', ['realm' => $uid]), [
        'grant_type' => 'refresh_token',
        'client_id' => $client->id,
        'client_secret' => $client->plainSecret,
        'refresh_token' => $firstRefreshToken,
    ]);
    $secondAccessToken = (string) $rotated->json('access_token');

    // Replay: the same, now-already-used refresh token is presented again -
    // either a client that lost the response and retried, or theft.
    $this->post(route('realm.passport.token', ['realm' => $uid]), [
        'grant_type' => 'refresh_token',
        'client_id' => $client->id,
        'client_secret' => $client->plainSecret,
        'refresh_token' => $firstRefreshToken,
    ])->assertStatus(400);

    // The whole family - including the token minted by the legitimate
    // rotation above, not just the reused one - must now be dead too.
    $this->postJson(route('realm.openid.introspection', ['realm' => $uid]), [
        'client_id' => $client->id,
        'client_secret' => $client->plainSecret,
        'token' => $secondAccessToken,
    ])->assertOk()->assertJson(['active' => false]);
});

test('a refreshed id_token keeps the sid and auth_time of the login, and back-channel logout uses that sid', function (): void {
    Http::fake();
    $community = newCommunity();
    $uid = $community->getShortCode();
    $user = TestLdap::member($community);
    $this->withSession(['auth_time' => 1700000000, 'auth_methods' => ['pwd', 'otp']]);
    [$client, , $refreshToken] = issueRealAccessTokenWithRefreshToken($community, $user);
    $client->forceFill(['back_channel_logout_uri' => 'https://example.test/backchannel'])->save();
    $claims = fn (string $jwt): array => json_decode(base64_decode(strtr(explode('.', $jwt)[1], '-_', '+/')), true);
    $login = Token::where('client_id', $client->id)->sole();

    $refreshed = $this->post(route('realm.passport.token', ['realm' => $uid]), [
        'grant_type' => 'refresh_token',
        'client_id' => $client->id,
        'client_secret' => $client->plainSecret,
        'refresh_token' => $refreshToken,
    ])->assertOk();
    $idToken = $claims((string) $refreshed->json('id_token'));

    expect($idToken['sid'])->toBe($login->id)
        ->and($idToken['auth_time'] ?? null)->toBe(1700000000)
        ->and($idToken['amr'] ?? null)->toBe(['pwd', 'otp']);

    resolve(OidcLogoutNotifier::class)->notify($user);
    app()->terminate();

    Http::assertSent(fn ($request): bool => $claims((string) $request['logout_token'])['sid'] === $login->id);
    Http::assertSentCount(1);
});

test('a client_credentials token with the openid scope comes without an id_token instead of failing', function (): void {
    $uid = newCommunity()->getShortCode();
    $client = resolve(ClientRepository::class)->createClientCredentialsGrantClient('Machine Client');
    $client->forceFill(['community_uid' => $uid])->save();

    $response = $this->post(route('realm.passport.token', ['realm' => $uid]), [
        'grant_type' => 'client_credentials',
        'client_id' => $client->id,
        'client_secret' => $client->plainSecret,
        'scope' => 'openid',
    ]);

    $response->assertOk()->assertJsonMissingPath('id_token');
    expect($response->json('access_token'))->toBeString();
});

test('the discovery document only advertises S256 for PKCE, not plain', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();

    $this->getJson("/$uid/.well-known/openid-configuration")
        ->assertOk()
        ->assertJsonFragment(['code_challenge_methods_supported' => ['S256']]);
});

test('an authorize request with code_challenge_method=plain is rejected', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $user = TestLdap::member($community);
    $this->actingAs($user);

    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('PKCE Plain Client', ['https://example.test/callback']);
    $client->forceFill(['community_uid' => $uid, 'requires_consent' => false])->save();

    $response = $this->get(route('realm.passport.authorizations.authorize', [
        'realm' => $uid,
        'client_id' => $client->id,
        'redirect_uri' => 'https://example.test/callback',
        'response_type' => 'code',
        'scope' => 'openid',
        'code_challenge' => str_repeat('a', 43),
        'code_challenge_method' => 'plain',
    ]));

    // RFC 6749 §4.1.2.1: the redirect_uri is valid, so the error goes back to the client
    parse_str((string) parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY), $query);
    expect((string) $response->headers->get('Location'))->toStartWith('https://example.test/callback?')
        ->and($query['error'] ?? null)->toBe('invalid_request')
        ->and($query['hint'] ?? null)->toBe('Code challenge method must be one of `S256`');
});

test('authorize errors after a valid redirect_uri go back to the client with state', function (array $params, string $error): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $this->actingAs(TestLdap::member($community));
    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('Error Client', ['https://example.test/callback']);
    $client->forceFill(['community_uid' => $uid, 'requires_consent' => false])->save();

    $response = $this->get(route('realm.passport.authorizations.authorize', [
        'realm' => $uid,
        'client_id' => $client->id,
        'redirect_uri' => 'https://example.test/callback',
        'response_type' => 'code',
        'scope' => 'openid',
        'state' => 'st4te',
        ...$params,
    ]));

    parse_str((string) parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY), $query);
    expect((string) $response->headers->get('Location'))->toStartWith('https://example.test/callback?')
        ->and($query['error'] ?? null)->toBe($error)
        ->and($query['state'] ?? null)->toBe('st4te');
})->with([
    'response_type' => [['response_type' => 'token'], 'unsupported_response_type'],
    'request object' => [['request' => 'eyJ...'], 'request_not_supported'],
    'request_uri' => [['request_uri' => 'https://example.test/req'], 'request_uri_not_supported'],
    'bad code_challenge' => [['code_challenge' => 'short', 'code_challenge_method' => 'S256'], 'invalid_request'],
]);

test('an authorize error for an unregistered redirect_uri is never redirected', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $this->actingAs(TestLdap::member($community));
    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('Error Client', ['https://example.test/callback']);
    $client->forceFill(['community_uid' => $uid])->save();

    $response = $this->get(route('realm.passport.authorizations.authorize', [
        'realm' => $uid,
        'client_id' => $client->id,
        'redirect_uri' => 'https://evil.example/callback',
        'response_type' => 'token',
    ]));

    expect((string) $response->headers->get('Location'))->not->toContain('evil.example');
});

test('an authorize request with code_challenge_method=S256 still completes the code flow', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $user = TestLdap::member($community);
    $this->actingAs($user);

    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('PKCE S256 Client', ['https://example.test/callback']);
    $client->forceFill(['community_uid' => $uid, 'requires_consent' => false])->save();

    $verifier = Str::random(64);
    $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

    $authorize = $this->get(route('realm.passport.authorizations.authorize', [
        'realm' => $uid,
        'client_id' => $client->id,
        'redirect_uri' => 'https://example.test/callback',
        'response_type' => 'code',
        'scope' => 'openid',
        'code_challenge' => $challenge,
        'code_challenge_method' => 'S256',
    ]));

    parse_str(parse_url((string) $authorize->headers->get('Location'), PHP_URL_QUERY), $query);

    $token = $this->post(route('realm.passport.token', ['realm' => $uid]), [
        'grant_type' => 'authorization_code',
        'client_id' => $client->id,
        'client_secret' => $client->plainSecret,
        'redirect_uri' => 'https://example.test/callback',
        'code' => $query['code'],
        'code_verifier' => $verifier,
    ]);

    $token->assertOk();
    expect($token->json('access_token'))->not->toBeEmpty();
});

test('the discovery document can hide custom scopes and follows the enabled grants', function (): void {
    $uid = newCommunity()->getShortCode();
    config(['openid.discovery.hide_scopes' => true]);
    Passport::$implicitGrantEnabled = true;
    Passport::$passwordGrantEnabled = true;

    try {
        $discovery = $this->getJson("/$uid/.well-known/openid-configuration")->assertOk()->json();
    } finally {
        Passport::$implicitGrantEnabled = false;
        Passport::$passwordGrantEnabled = false;
    }

    expect($discovery['scopes_supported'])->not->toContain('groups')
        ->and($discovery['grant_types_supported'])->toContain('implicit', 'password')
        ->and($discovery['response_types_supported'])->toBe(['code', 'token']);
});

test('a refresh token whose row is gone is refused', function (): void {
    $community = newCommunity();
    $user = TestLdap::member($community);
    [$client, , $refreshToken] = issueRealAccessTokenWithRefreshToken($community, $user);
    RefreshToken::query()->delete();

    $this->post(route('realm.passport.token', ['realm' => $community->getShortCode()]), [
        'grant_type' => 'refresh_token',
        'client_id' => $client->id,
        'client_secret' => $client->plainSecret,
        'refresh_token' => $refreshToken,
    ])->assertStatus(400);
});

test('replaying a rotated refresh token whose access token is gone is still refused', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $user = TestLdap::member($community);
    [$client, , $refreshToken] = issueRealAccessTokenWithRefreshToken($community, $user);
    $redeem = fn () => $this->post(route('realm.passport.token', ['realm' => $uid]), [
        'grant_type' => 'refresh_token',
        'client_id' => $client->id,
        'client_secret' => $client->plainSecret,
        'refresh_token' => $refreshToken,
    ]);
    $redeem()->assertOk();
    Token::query()->delete();

    $redeem()->assertStatus(400);
});
