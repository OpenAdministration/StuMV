<?php

use App\Ldap\Community;
use App\Models\PassportClient;
use App\Models\RealmTerms;
use App\Models\RealmTermsVersion;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\ClientRepository;
use Tests\Support\TestLdap;

function silentClient(Community $community): PassportClient
{
    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('Silent App', ['https://example.test/callback']);
    $client->forceFill(['community_uid' => $community->getShortCode(), 'requires_consent' => false])->save();

    return $client;
}

/** @param  array<string, mixed>  $extra */
function silentAuthorize(Community $community, PassportClient $client, array $extra = []): TestResponse
{
    return test()->get(route('realm.passport.authorizations.authorize', [
        'realm' => $community->getShortCode(),
        'client_id' => $client->id,
        'redirect_uri' => 'https://example.test/callback',
        'response_type' => 'code',
        'scope' => 'openid',
        'state' => 'st4te',
        'prompt' => 'none',
        ...$extra,
    ]));
}

/** @return array<string, string> */
function callbackQuery(TestResponse $response): array
{
    $location = (string) $response->headers->get('Location');
    expect($location)->toStartWith('https://example.test/callback?');
    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

    return $query;
}

test('prompt=none still completes silently when nothing needs the user', function (): void {
    $community = newCommunity();
    test()->actingAs(TestLdap::member($community));

    $query = callbackQuery(silentAuthorize($community, silentClient($community)));

    expect($query)->toHaveKey('code')->and($query['state'])->toBe('st4te');
});

test('prompt=none answers login_required without logging out', function (string $case): void {
    $community = newCommunity();
    $client = silentClient($community);
    $user = TestLdap::member($case === 'other realm' ? newCommunity() : $community);
    test()->actingAs($user);
    if ($case === 'max_age') {
        session(['auth_time' => time() - 600]);
    }

    $query = callbackQuery(silentAuthorize($community, $client, $case === 'max_age' ? ['max_age' => 60] : []));

    expect($query['error'])->toBe('login_required')->and($query['state'])->toBe('st4te');
    $this->assertAuthenticatedAs($user);
})->with(['other realm', 'max_age']);

test('prompt=none answers interaction_required instead of showing a page', function (string $case): void {
    $community = newCommunity();
    $client = silentClient($community);
    $user = TestLdap::member($community);
    if ($case === 'unverified email') {
        $user->forceFill(['email_verified_at' => null])->save();
    } else {
        RealmTerms::updateOrCreate(['realm' => $community->getShortCode()], ['enabled' => true]);
        RealmTermsVersion::create(['realm' => $community->getShortCode(), 'content' => '<p>Sei nett.</p>']);
    }
    test()->actingAs($user);

    $query = callbackQuery(silentAuthorize($community, $client));

    expect($query['error'])->toBe('interaction_required')->and($query['state'])->toBe('st4te');
    $this->assertAuthenticatedAs($user);
})->with(['unverified email', 'terms not accepted']);

test('prompt=none with an unknown redirect_uri redirects nowhere', function (): void {
    $community = newCommunity();
    test()->actingAs(TestLdap::member(newCommunity()));

    $response = silentAuthorize($community, silentClient($community), ['redirect_uri' => 'https://evil.example/callback']);

    expect((string) $response->headers->get('Location'))->not->toContain('evil.example');
});

test('a login forced by max_age is accepted on return even within the same second', function (): void {
    $community = newCommunity();
    $client = silentClient($community);
    $user = TestLdap::member($community);
    test()->actingAs($user);
    session(['auth_time' => time() - 600]);

    $params = ['max_age' => 0];
    $first = silentAuthorize($community, $client, ['prompt' => '', ...$params]);
    expect((string) $first->headers->get('Location'))->toContain('/login');

    // what the login form does: sign in, stamp auth_time, keep the session
    test()->actingAs($user);
    session(['auth_time' => (int) session('oidc_reauth_requested_at')]);

    $query = callbackQuery(silentAuthorize($community, $client, ['prompt' => '', ...$params]));
    expect($query)->toHaveKey('code');
});
