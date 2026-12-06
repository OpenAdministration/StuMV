<?php

use App\Livewire\Committee\AddUserToRole;
use App\Livewire\Committee\EditRole;
use App\Livewire\Committee\NewRole;
use App\Models\RoleMembership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\TestLdap;

uses(RefreshDatabase::class);

test('a moderator can create a role in a committee', function (): void {
    $community = newCommunity();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    actingAsModerator($community);

    Livewire::test(NewRole::class, ['realm' => $community, 'ou' => 'fsr'])
        ->set('cn', 'kasse')
        ->set('description', 'Kassenwart')
        ->call('save')
        ->assertHasNoErrors();

    expect($committee->roles()->where('cn', 'kasse')->exists())->toBeTrue();
});

test('moderators is reserved as a role name since it names the committee\'s hidden moderators group', function (): void {
    $community = newCommunity();
    TestLdap::makeCommittee($community, 'fsr');
    actingAsModerator($community);

    Livewire::test(NewRole::class, ['realm' => $community, 'ou' => 'fsr'])
        ->set('cn', 'moderators')
        ->set('description', 'Sneaky Role')
        ->call('save')
        ->assertHasErrors('cn');
});

test('a moderator can rename a role', function (): void {
    $community = newCommunity();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    TestLdap::makeRole($committee, 'mitglied');
    actingAsModerator($community);

    Livewire::test(EditRole::class, ['realm' => $community, 'ou' => 'fsr', 'cn' => 'mitglied'])
        ->set('description', 'Ordentliches Mitglied')
        ->call('save')
        ->assertHasNoErrors();

    $role = $committee->roles()->where('cn', 'mitglied')->first();
    expect($role->getFirstAttribute('description'))->toBe('Ordentliches Mitglied');
});

test('a moderator can add a community member to a role', function (): void {
    $community = newCommunity();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    TestLdap::makeRole($committee, 'mitglied');
    $member = TestLdap::member($community);
    actingAsModerator($community);

    Livewire::test(AddUserToRole::class, ['realm' => $community, 'ou' => 'fsr', 'cn' => 'mitglied'])
        ->set('usernames', [$member->username])
        ->set('start_date', today()->format('Y-m-d'))
        ->call('save')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('role_user_relation', [
        'role_cn' => 'mitglied',
        'committee_dn' => $committee->getDn(),
        'username' => $member->username,
    ]);
});

test('a community member who never signed in can be added to a role', function (): void {
    $community = newCommunity();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    TestLdap::makeRole($committee, 'mitglied');
    // LDAP only, like a hand-made account - no user row yet
    $ldapUser = TestLdap::makeUser(null, $community);
    $username = $ldapUser->getFirstAttribute('uid');
    actingAsModerator($community);

    Livewire::test(AddUserToRole::class, ['realm' => $community, 'ou' => 'fsr', 'cn' => 'mitglied'])
        ->set('usernames', [$username])
        ->set('start_date', today()->format('Y-m-d'))
        ->call('save')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('role_user_relation', ['username' => $username, 'realm' => $community->getShortCode()]);
    $this->assertDatabaseHas('user', [
        'username' => $username,
        'realm' => $community->getShortCode(),
        'uid' => $ldapUser->getConvertedGuid(),
    ]);
});

test('the add-user-to-role select excludes members already active in the role', function (): void {
    $community = newCommunity();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    TestLdap::makeRole($committee, 'mitglied');
    $existingMember = TestLdap::member($community);
    $eligibleMember = TestLdap::member($community);
    RoleMembership::create([
        'role_cn' => 'mitglied',
        'committee_dn' => $committee->getDn(),
        'username' => $existingMember->username,
        'from' => today()->subMonth(),
    ]);
    actingAsModerator($community);

    $usernames = Livewire::test(AddUserToRole::class, ['realm' => $community, 'ou' => 'fsr', 'cn' => 'mitglied'])
        ->viewData('users')
        ->map(fn ($user) => $user->getFirstAttribute('uid'));

    expect($usernames)->toContain($eligibleMember->username)
        ->not->toContain($existingMember->username);
});

test('a user who is not a member of the community cannot be added to a role', function (): void {
    $community = newCommunity();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    TestLdap::makeRole($committee, 'mitglied');
    // An LDAP user that exists but is not a member of this community.
    $outsider = TestLdap::makeUser();
    actingAsModerator($community);

    Livewire::test(AddUserToRole::class, ['realm' => $community, 'ou' => 'fsr', 'cn' => 'mitglied'])
        ->set('usernames', [$outsider->getFirstAttribute('uid')])
        ->set('start_date', today()->format('Y-m-d'))
        ->call('save')
        ->assertHasErrors('usernames.0');

    // Scoped to this test's own committee/role/username, not a bare global
    // count - a stray row anywhere else in the table (e.g. from an unrelated
    // test elsewhere in the suite) isn't this test's concern.
    expect(RoleMembership::where('committee_dn', $committee->getDn())
        ->where('role_cn', 'mitglied')
        ->where('username', $outsider->getFirstAttribute('uid'))
        ->count())->toBe(0);
});

test('an unknown username is rejected with a validation error, not a crash', function (): void {
    $community = newCommunity();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    TestLdap::makeRole($committee, 'mitglied');
    actingAsModerator($community);

    // Regression: previously UserIsMember let unknown usernames through and the
    // RoleMembership insert then hit the username foreign key (500).
    $ghostUsername = 'ghost-'.uniqid();

    Livewire::test(AddUserToRole::class, ['realm' => $community, 'ou' => 'fsr', 'cn' => 'mitglied'])
        ->set('usernames', [$ghostUsername])
        ->set('start_date', today()->format('Y-m-d'))
        ->call('save')
        ->assertHasErrors('usernames.0');

    // Scoped to this test's own committee/role/username, not a bare global
    // count - a stray row anywhere else in the table (e.g. from an unrelated
    // test elsewhere in the suite) isn't this test's concern.
    expect(RoleMembership::where('committee_dn', $committee->getDn())
        ->where('role_cn', 'mitglied')
        ->where('username', $ghostUsername)
        ->count())->toBe(0);
});

test('a role short name that already exists in the committee is rejected', function (): void {
    $community = newCommunity();
    TestLdap::makeRole(TestLdap::makeCommittee($community, 'fsr'), 'kasse');
    actingAsModerator($community);

    Livewire::test(NewRole::class, ['realm' => $community, 'ou' => 'fsr'])
        ->set('cn', 'kasse')
        ->set('description', 'Kassenwart')
        ->call('save')
        ->assertHasErrors('cn');
});

test('the add-member form for an unknown role falls back to its cn', function (): void {
    $community = newCommunity();
    TestLdap::makeCommittee($community, 'fsr');
    actingAsModerator($community);

    Livewire::test(AddUserToRole::class, ['realm' => $community, 'ou' => 'fsr', 'cn' => 'geist'])
        ->assertOk()
        ->assertSee('geist');
});
