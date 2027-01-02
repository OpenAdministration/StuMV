<?php

use App\Ldap\User as LdapUser;
use App\Livewire\Profile\Account;
use App\Models\AccountDeletionMark;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Support\TestLdap;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Notification::fake();
    config(['accounts.inactive_after_days' => 365, 'accounts.deletion_grace_days' => 30]);
});

test('a realm admin can exclude an account that never logged in from the cleanup', function (): void {
    $community = newCommunity();
    $ldap = TestLdap::makeUser(community: $community);
    actingAsAdmin($community);

    Livewire::test(Account::class, ['realm' => $community, 'username' => $ldap->getFirstAttribute('uid')])
        ->assertSee(__('profile.keep_when_inactive'))
        ->set('keepWhenInactive', true)
        ->assertHasNoErrors();

    expect(User::where('uid', $ldap->getConvertedGuid())->sole()->keep_when_inactive)->toBeTrue()
        ->and(ActivityLog::where('action', 'member.kept_when_inactive')->exists())->toBeTrue();

    $this->travel(400)->days();
    $this->artisan('app:mark-inactive-accounts', ['realm' => $community->getShortCode()])->assertExitCode(0);

    expect(AccountDeletionMark::where('ldap_uid', $ldap->getConvertedGuid())->exists())->toBeFalse();
});

test('excluding an account removes its mark', function (): void {
    $community = newCommunity();
    $ldap = TestLdap::makeUser(community: $community);
    $this->travel(400)->days();
    $this->artisan('app:mark-inactive-accounts', ['realm' => $community->getShortCode()])->assertExitCode(0);
    expect(AccountDeletionMark::count())->toBe(1);

    actingAsAdmin($community);
    Livewire::test(Account::class, ['realm' => $community, 'username' => $ldap->getFirstAttribute('uid')])
        ->set('keepWhenInactive', true);

    expect(AccountDeletionMark::where('ldap_uid', $ldap->getConvertedGuid())->exists())->toBeFalse();
});

test('the deletion run keeps an excluded account that is still marked', function (): void {
    $community = newCommunity();
    $ldap = TestLdap::makeUser(community: $community);
    $user = TestLdap::databaseUser($ldap, $community);
    $this->travel(400)->days();
    $this->artisan('app:mark-inactive-accounts', ['realm' => $community->getShortCode()])->assertExitCode(0);
    $user->forceFill(['keep_when_inactive' => true])->save();
    $this->travel(31)->days();

    $this->artisan('app:delete-marked-accounts')->assertExitCode(0);

    expect(LdapUser::query()->findByGuid($ldap->getConvertedGuid()))->not->toBeNull()
        ->and(AccountDeletionMark::count())->toBe(0);
});

test('only realm admins see the switch, and only while the cleanup is configured', function (): void {
    $community = newCommunity();
    $target = TestLdap::member($community);

    actingAsModerator($community);
    Livewire::test(Account::class, ['realm' => $community, 'username' => $target->username])
        ->assertDontSee(__('profile.keep_when_inactive'));

    actingAsAdmin($community);
    config(['accounts.inactive_after_days' => null]);
    Livewire::test(Account::class, ['realm' => $community, 'username' => $target->username])
        ->assertDontSee(__('profile.keep_when_inactive'));
});

test('a non-admin cannot set the exclusion', function (): void {
    $community = newCommunity();
    $target = TestLdap::member($community);
    $this->actingAs($target);

    Livewire::test(Account::class, ['realm' => $community, 'username' => $target->username])
        ->set('keepWhenInactive', true)
        ->assertForbidden();

    expect(User::where('username', $target->username)->value('keep_when_inactive'))->toBeFalsy();
});
