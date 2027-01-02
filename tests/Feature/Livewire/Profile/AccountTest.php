<?php

use App\Jobs\SyncPeopleToMailmanLists;
use App\Ldap\User as LdapUser;
use App\Livewire\Profile\Account;
use App\Models\ActivityLog;
use App\Models\User as DbUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Token;
use Livewire\Livewire;
use Tests\Support\TestLdap;

uses(RefreshDatabase::class);

test('a super admin sees the account-active switch and can disable a user', function (): void {
    $community = newCommunity();
    $target = TestLdap::member($community);
    actingAsSuperAdmin();

    Livewire::test(Account::class, ['realm' => $community, 'username' => $target->username])
        ->assertSee(__('profile.user_is_active'))
        ->set('userIsActive', false)
        ->assertHasNoErrors();

    // pwdAccountLockedTime is an operational attribute, so it must be
    // explicitly named in the select or the server won't return it.
    $ldap = LdapUser::query()
        ->select(['*', 'pwdAccountLockedTime'])
        ->where('uid', '=', $target->username)
        ->first();
    expect($ldap->getFirstAttribute('pwdAccountLockedTime'))->toBe('00000101000000Z');
});

test('locking or unlocking a user syncs their mailing lists', function (bool $active): void {
    Bus::fake();
    $community = newCommunity();
    $target = TestLdap::member($community);
    if ($active) {
        $ldap = TestLdap::findByUsername($target->username);
        $ldap->setAttribute('pwdAccountLockedTime', '00000101000000Z');
        $ldap->save();
    }
    actingAsAdmin($community);

    Livewire::test(Account::class, ['realm' => $community, 'username' => $target->username])
        ->set('userIsActive', $active);

    Bus::assertDispatchedSync(SyncPeopleToMailmanLists::class, fn (SyncPeopleToMailmanLists $job): bool => $job->usernames === [$target->username]);
})->with(['lock' => false, 'unlock' => true]);

test('a realm admin sees the account-active switch and can disable a user', function (): void {
    $community = newCommunity();
    $target = TestLdap::member($community);
    actingAsAdmin($community);

    Livewire::test(Account::class, ['realm' => $community, 'username' => $target->username])
        ->assertSee(__('profile.user_is_active'))
        ->set('userIsActive', false)
        ->assertHasNoErrors();

    $ldap = LdapUser::query()
        ->select(['*', 'pwdAccountLockedTime'])
        ->where('uid', '=', $target->username)
        ->first();
    expect($ldap->getFirstAttribute('pwdAccountLockedTime'))->toBe('00000101000000Z')
        ->and(ActivityLog::sole()->only(['action', 'subject_id']))->toBe(['action' => 'member.locked', 'subject_id' => $target->uid]);
});

test('locking a user ends their sessions and revokes their tokens', function (): void {
    $community = newCommunity();
    $target = TestLdap::member($community);
    DB::table('sessions')->insert(['id' => 'target-'.bin2hex(random_bytes(8)), 'user_id' => $target->id, 'payload' => '', 'last_activity' => now()->timestamp]);
    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('SSO App', ['https://example.test/callback']);
    $token = Token::forceCreate([
        'id' => bin2hex(random_bytes(40)),
        'user_id' => $target->id,
        'client_id' => $client->id,
        'scopes' => [],
        'revoked' => false,
        'expires_at' => now()->addHour(),
    ]);
    actingAsAdmin($community);

    Livewire::test(Account::class, ['realm' => $community, 'username' => $target->username])
        ->set('userIsActive', false)
        ->assertHasNoErrors();

    expect(DB::table('sessions')->where('user_id', $target->id)->exists())->toBeFalse()
        ->and($token->fresh()->revoked)->toBeTrue();
});

test('a realm admin can re-enable a previously disabled user', function (): void {
    $community = newCommunity();
    $target = TestLdap::member($community);
    actingAsAdmin($community);

    $ldap = TestLdap::findByUsername($target->username);
    $ldap->setAttribute('pwdAccountLockedTime', '00000101000000Z');
    $ldap->save();

    Livewire::test(Account::class, ['realm' => $community, 'username' => $target->username])
        ->set('userIsActive', true)
        ->assertHasNoErrors();

    $fresh = LdapUser::query()
        ->select(['*', 'pwdAccountLockedTime'])
        ->where('uid', '=', $target->username)
        ->first();
    expect($fresh->hasAttribute('pwdAccountLockedTime'))->toBeFalse()
        ->and(ActivityLog::sole()->action)->toBe('member.unlocked');
});

test('a disabled user shows as inactive when the account tab loads', function (): void {
    $community = newCommunity();
    $target = TestLdap::member($community);
    actingAsSuperAdmin();

    $ldap = TestLdap::findByUsername($target->username);
    $ldap->setAttribute('pwdAccountLockedTime', '00000101000000Z');
    $ldap->save();

    Livewire::test(Account::class, ['realm' => $community, 'username' => $target->username])
        ->assertSet('userIsActive', false);
});

test('a super admin can re-enable a previously disabled user', function (): void {
    $community = newCommunity();
    $target = TestLdap::member($community);
    actingAsSuperAdmin();

    $ldap = TestLdap::findByUsername($target->username);
    $ldap->setAttribute('pwdAccountLockedTime', '00000101000000Z');
    $ldap->save();

    Livewire::test(Account::class, ['realm' => $community, 'username' => $target->username])
        ->assertSet('userIsActive', false)
        ->set('userIsActive', true)
        ->assertHasNoErrors();

    $fresh = LdapUser::query()
        ->select(['*', 'pwdAccountLockedTime'])
        ->where('uid', '=', $target->username)
        ->first();
    expect($fresh->hasAttribute('pwdAccountLockedTime'))->toBeFalse();
});

test('a regular user does not see the account-active switch on their own account tab', function (): void {
    $community = newCommunity();
    $user = actingAsMember($community);

    Livewire::test(Account::class, ['realm' => $community, 'username' => $user->username])
        ->assertDontSee(__('profile.user_is_active'));
});

test('a non-superadmin cannot lock their own account by tampering with the field directly', function (): void {
    $community = newCommunity();
    $user = actingAsMember($community);

    Livewire::test(Account::class, ['realm' => $community, 'username' => $user->username])
        ->set('userIsActive', false)
        ->assertForbidden();

    $ldap = LdapUser::query()
        ->select(['*', 'pwdAccountLockedTime'])
        ->where('uid', '=', $user->username)
        ->first();
    expect($ldap->hasAttribute('pwdAccountLockedTime'))->toBeFalse();
});

test('a non-superadmin cannot re-enable a locked account by tampering with the field directly', function (): void {
    $community = newCommunity();
    $user = actingAsMember($community);

    $ldap = TestLdap::findByUsername($user->username);
    $ldap->setAttribute('pwdAccountLockedTime', '00000101000000Z');
    $ldap->save();

    Livewire::test(Account::class, ['realm' => $community, 'username' => $user->username])
        ->set('userIsActive', true)
        ->assertForbidden();

    $fresh = LdapUser::query()
        ->select(['*', 'pwdAccountLockedTime'])
        ->where('uid', '=', $user->username)
        ->first();
    expect($fresh->hasAttribute('pwdAccountLockedTime'))->toBeTrue();
});

test('a user can delete their own account and is logged out', function (): void {
    $community = newCommunity();
    $user = actingAsMember($community);

    Livewire::test(Account::class, ['realm' => $community, 'username' => $user->username])
        ->set('deleteConfirmation', $user->username)
        ->call('deleteAccount')
        ->assertHasNoErrors()
        ->assertRedirect(route('realm.login', ['realm' => $community->getShortCode()]));

    expect(LdapUser::query()->in($community->peopleDn())->where('uid', '=', $user->username)->first())->toBeNull()
        ->and(DbUser::whereKey($user->id)->exists())->toBeFalse()
        ->and(ActivityLog::where('action', 'member.deleted')->exists())->toBeTrue();
    $this->assertGuest();
});

test('deleting an account requires the username as confirmation', function (): void {
    $community = newCommunity();
    $user = actingAsMember($community);

    Livewire::test(Account::class, ['realm' => $community, 'username' => $user->username])
        ->set('deleteConfirmation', 'wrong')
        ->call('deleteAccount')
        ->assertHasErrors('deleteConfirmation');

    expect(LdapUser::query()->in($community->peopleDn())->where('uid', '=', $user->username)->first())->not->toBeNull();
    $this->assertAuthenticated();
});

test('a realm admin cannot delete another account', function (): void {
    $community = newCommunity();
    $target = TestLdap::member($community);
    actingAsAdmin($community);

    Livewire::test(Account::class, ['realm' => $community, 'username' => $target->username])
        ->assertDontSee(__('profile.delete_account'))
        ->set('deleteConfirmation', $target->username)
        ->call('deleteAccount')
        ->assertForbidden();

    expect(LdapUser::query()->in($community->peopleDn())->where('uid', '=', $target->username)->first())->not->toBeNull();
});

test('a super admin can delete another account and stays logged in', function (): void {
    $community = newCommunity();
    $target = TestLdap::member($community);
    $admin = actingAsSuperAdmin();

    Livewire::test(Account::class, ['realm' => $community, 'username' => $target->username])
        ->set('deleteConfirmation', $target->username)
        ->call('deleteAccount')
        ->assertHasNoErrors()
        ->assertRedirect(route('realms.members', ['realm' => $community->getShortCode()]));

    expect(LdapUser::query()->in($community->peopleDn())->where('uid', '=', $target->username)->first())->toBeNull();
    $this->assertAuthenticatedAs($admin);
});

test('an admin can keep a locked account on the mailing lists', function (): void {
    Bus::fake();
    $community = newCommunity();
    $target = TestLdap::member($community);
    $ldap = TestLdap::findByUsername($target->username);
    $ldap->setAttribute('pwdAccountLockedTime', '00000101000000Z');
    $ldap->save();
    makeMailmanList(['realm' => $community->getShortCode(), 'mailman_list_id' => 'newsletter.lists.example.org'], [TestLdap::makeGroup($community, 'newsletter')->getDn()]);
    actingAsAdmin($community);

    Livewire::test(Account::class, ['realm' => $community, 'username' => $target->username])
        ->assertSee(__('profile.keep_on_lists_when_locked'))
        ->set('keepOnListsWhenLocked', true)
        ->assertHasNoErrors();

    expect($target->fresh()->keep_on_lists_when_locked)->toBeTrue()
        ->and(ActivityLog::where('action', 'member.kept_on_lists_when_locked')->exists())->toBeTrue();
    Bus::assertDispatchedSync(SyncPeopleToMailmanLists::class, fn (SyncPeopleToMailmanLists $job): bool => $job->usernames === [$target->username]);
});

test('the mailing list switch is only shown for locked accounts in realms with lists', function (bool $locked, bool $hasList): void {
    $community = newCommunity();
    $target = TestLdap::member($community);
    if ($locked) {
        $ldap = TestLdap::findByUsername($target->username);
        $ldap->setAttribute('pwdAccountLockedTime', '00000101000000Z');
        $ldap->save();
    }
    if ($hasList) {
        makeMailmanList(['realm' => $community->getShortCode(), 'mailman_list_id' => 'newsletter.lists.example.org'], [TestLdap::makeGroup($community, 'newsletter')->getDn()]);
    }
    actingAsAdmin($community);

    Livewire::test(Account::class, ['realm' => $community, 'username' => $target->username])
        ->assertDontSee(__('profile.keep_on_lists_when_locked'));
})->with(['active with list' => [false, true], 'locked without list' => [true, false]]);

test('deleting another account returns to the page it was opened from', function (): void {
    $community = newCommunity();
    $target = TestLdap::member($community);
    actingAsSuperAdmin();
    $markedList = route('tools.marked-for-deletion', ['realm' => $community->getShortCode()]);
    session()->setPreviousUrl($markedList);

    Livewire::test(Account::class, ['realm' => $community, 'username' => $target->username])
        ->set('deleteConfirmation', $target->username)
        ->call('deleteAccount')
        ->assertRedirect($markedList);
});

test('deleting another account opened from its profile returns to the members', function (): void {
    $community = newCommunity();
    $target = TestLdap::member($community);
    actingAsSuperAdmin();
    session()->setPreviousUrl(route('profile', ['realm' => $community->getShortCode(), 'username' => $target->username]));

    Livewire::test(Account::class, ['realm' => $community, 'username' => $target->username])
        ->set('deleteConfirmation', $target->username)
        ->call('deleteAccount')
        ->assertRedirect(route('realms.members', ['realm' => $community->getShortCode()]));
});
