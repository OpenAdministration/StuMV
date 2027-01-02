<?php

use App\Models\User;
use Tests\Support\TestLdap;

test('a locked user is logged out on their very next request', function (): void {
    $community = newCommunity();
    $user = actingAsMember($community);
    $uid = $community->getShortCode();

    // Sanity check: the session works before the account is locked.
    $this->get("/$uid/profile/".$user->username)->assertStatus(200);

    $ldap = TestLdap::findByUsername($user->username);
    $ldap->setAttribute('pwdAccountLockedTime', '00000101000000Z');
    $ldap->save();

    $this->get("/$uid/profile/".$user->username)->assertRedirect(route('realm.login', ['realm' => $uid]));

    $this->assertGuest();
});

test('an active user is not affected by the lock check', function (): void {
    $community = newCommunity();
    $user = actingAsMember($community);
    $uid = $community->getShortCode();

    $this->get("/$uid/profile/".$user->username)->assertStatus(200);

    $this->assertAuthenticated();
});

test('a user whose LDAP entry was deleted is logged out', function (): void {
    $community = newCommunity();
    $user = actingAsMember($community);
    $uid = $community->getShortCode();

    TestLdap::findByUsername($user->username)->delete();

    $this->get("/$uid/profile/".$user->username)->assertRedirect(route('realm.login', ['realm' => $uid]));

    $this->assertGuest();
});

test('a session from before the realm split is logged out instead of crashing', function (bool $withLdapEntry): void {
    $community = newCommunity();
    $ldap = TestLdap::makeUser(community: $community);
    $user = TestLdap::databaseUser($ldap);
    if (! $withLdapEntry) {
        $user->forceFill(['uid' => null])->save();
    }
    $this->actingAs($user);

    $this->get(route('realms.dashboard', ['realm' => $community->getShortCode()]))
        ->assertRedirect(route('login'))
        ->assertSessionHas('status', __('auth.session_outdated'));

    $this->assertGuest();
})->with(['without LDAP entry' => false, 'with LDAP entry' => true]);

test('a user without an LDAP entry gets no permissions instead of an exception', function (): void {
    $community = newCommunity();
    $user = TestLdap::databaseUser(TestLdap::makeUser(community: $community), $community);
    $user->forceFill(['uid' => null])->save();

    expect($user->can('superadmin', User::class))->toBeFalse()
        ->and($user->can('member', $community))->toBeFalse()
        ->and($user->can('moderator', $community))->toBeFalse()
        ->and($user->can('admin', $community))->toBeFalse();
});
