<?php

use App\Entities\IdentityEntity;
use App\Ldap\Community;
use App\Models\ActivityLog;
use App\Models\PassportClient;
use App\Models\RealmBranding;
use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\GenericUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Token;
use Tests\Support\TestLdap;

uses(RefreshDatabase::class);

test('there is no branding without a realm', function (): void {
    expect(RealmBranding::forRealm(null))->toBeNull()
        ->and(RealmBranding::forRealm(''))->toBeNull();
});

test('the current user is required behind the auth middleware', function (): void {
    User::current();
})->throws(AuthenticationException::class);

test('an account without an LDAP entryUUID cannot be an OIDC subject', function (): void {
    $user = User::factory()->create(['uid' => null]);

    (new IdentityEntity)->setIdentifier((string) $user->id);
})->throws(RuntimeException::class, 'has no LDAP entryUUID');

test('consent without scopes is remembered once any token was granted', function (): void {
    $user = TestLdap::member(newCommunity());
    $client = PassportClient::find(resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('App', ['https://app.example.com/callback'])->id);
    $client->forceFill(['requires_consent' => true])->save();

    expect($client->skipsAuthorization($user, []))->toBeFalse();

    Token::create(['id' => Str::random(80), 'user_id' => $user->id, 'client_id' => $client->id, 'scopes' => [], 'revoked' => false, 'expires_at' => now()->subDay()]);

    expect($client->skipsAuthorization($user, []))->toBeTrue();
});

test('an update that changed nothing is not logged', function (): void {
    $community = newCommunity();
    $mapping = makeMailmanList(['realm' => $community->getShortCode(), 'mailman_list_id' => 'a.lists.example.org'], [TestLdap::makeGroup($community, 'newsletter')->getDn()]);
    $before = $mapping->activityLogSnapshot();

    $mapping->recordAction('updated', before: $before);

    expect(ActivityLog::count())->toBe(0);
});

test('only superadmins moderate the admin realm', function (): void {
    $admin = Community::findOrFailByUid(Community::ADMIN_REALM_UID);

    expect(actingAsMember(newCommunity())->can('moderator', $admin))->toBeFalse()
        ->and(actingAsSuperAdmin()->can('moderator', $admin))->toBeTrue();
});

test('a login of a non-database user does not stamp a login time', function (): void {
    event(new Login('web', new GenericUser(['id' => 1]), false));

    expect(User::whereNotNull('last_login_at')->exists())->toBeFalse();
});
