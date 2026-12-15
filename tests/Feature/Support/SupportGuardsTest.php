<?php

use App\Enums\TwoFactorMode;
use App\Models\PassportClient;
use App\Models\RealmSecuritySetting;
use App\Models\User;
use App\Services\Oidc\BackChannelLogoutTokenBuilder;
use App\Support\Accounts\AccountPurger;
use App\Support\Auth\EndsAuthenticatedSession;
use App\Support\Auth\TwoFactorEnforcement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Laravel\Passport\ClientRepository;
use Tests\Support\TestLdap;

uses(RefreshDatabase::class);

test('purging an account whose LDAP entry is gone still removes its database rows', function (): void {
    $community = newCommunity();
    $user = TestLdap::member($community);
    $user->ldap()->delete();

    AccountPurger::purge($community, $user->username);

    expect(User::find($user->id))->toBeNull();
});

test('two-factor setup is not demanded from an account missing from LDAP', function (): void {
    $community = newCommunity();
    RealmSecuritySetting::updateOrCreate(['realm' => $community->getShortCode()], ['two_factor_mode' => TwoFactorMode::Required]);
    $user = TestLdap::member($community);
    $user->ldap()->delete();

    expect(TwoFactorEnforcement::requiresEnrollment($user, resolve('session')->driver()))->toBeFalse();
});

test('a logout token needs a subject', function (): void {
    $client = PassportClient::find(resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('App', ['https://app.example.com/callback'])->id);

    resolve(BackChannelLogoutTokenBuilder::class)->build($client, '', 'sid');
})->throws(InvalidArgumentException::class, 'needs a subject');

test('ending a session without a signed-in user notifies no client', function (): void {
    Bus::fake();

    resolve(EndsAuthenticatedSession::class)->end();

    Bus::assertNothingDispatched();
});
