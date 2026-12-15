<?php

use App\Ldap\Committee;
use App\Ldap\Community;
use App\Ldap\Group;
use App\Livewire\Committee\AddUserToRole;
use App\Livewire\Committee\NewCommittee;
use App\Livewire\Group\NewGroup;
use App\Models\GroupMembership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LdapRecord\Models\OpenLDAP\OrganizationalUnit;
use Livewire\Livewire;
use Tests\Support\TestLdap;

uses(RefreshDatabase::class);

test('a superadmin can manage committees, roles and groups in the admin realm', function (): void {
    $user = actingAsSuperAdmin();
    $realm = Community::findOrFailByUid('admin');
    $ou = 'ops'.bin2hex(random_bytes(3));
    $cn = 'grp'.bin2hex(random_bytes(3));

    Livewire::test(NewCommittee::class, ['realm' => $realm])
        ->set('ou', $ou)
        ->set('description', 'Operations')
        ->call('save')
        ->assertHasNoErrors();
    $committee = Committee::findByNameOrFail('admin', $ou);
    TestLdap::track($committee);

    Livewire::test(AddUserToRole::class, ['realm' => $realm, 'ou' => $ou, 'cn' => 'mitglied'])
        ->set('usernames', [$user->username])
        ->call('save')
        ->assertHasNoErrors();

    Livewire::test(NewGroup::class, ['realm' => $realm])
        ->set('cn', $cn)
        ->set('name', 'Operations')
        ->call('save')
        ->assertHasNoErrors();
    $group = Group::findOrFail(Group::dnFrom('admin', $cn));
    TestLdap::track($group);

    GroupMembership::create(['group_dn' => $group->getDn(), 'role_dn' => "cn=mitglied,{$committee->getDn()}"]);
    $this->artisan('ldap:sync-groups', ['community' => 'admin'])->assertSuccessful();
    expect(Group::findOrFail($group->getDn())->getAttribute('uniqueMember'))->toContain($user->ldap()->getDn());

    foreach ([
        route('realms.dashboard', 'admin'),
        route('committees.list', 'admin'),
        route('committees.new', 'admin'),
        route('committees.roles', ['admin', $ou]),
        route('committees.edit', ['admin', $ou]),
        route('committees.roles.new', ['admin', $ou]),
        route('committees.roles.members', ['admin', $ou, 'mitglied']),
        route('committees.roles.add-member', ['admin', $ou, 'mitglied']),
        route('realms.groups', 'admin'),
        route('realms.groups.new', 'admin'),
        route('realms.groups.edit', ['admin', $cn]),
        route('realms.groups.roles', ['admin', $cn]),
        route('realms.groups.roles.add', ['admin', $cn]),
        route('realms.groups.members', ['admin', $cn]),
    ] as $url) {
        $this->get($url)->assertOk();
    }
});

test('the admin realm has no moderators, not even for committees', function (): void {
    actingAsSuperAdmin();
    $ou = TestLdap::makeCommittee(Community::findOrFailByUid('admin'))->getShortName();

    $this->get(route('committees.roles', ['admin', $ou]))->assertOk()->assertDontSee(route('committees.moderators', ['admin', $ou]));
    $this->get(route('committees.moderators', ['admin', $ou]))->assertNotFound();
    $this->get(route('committees.moderators.new', ['admin', $ou]))->assertNotFound();
    $this->get(route('realms.mods', 'admin'))->assertNotFound();
    $this->get(route('realms.admins', 'admin'))->assertNotFound();
});

test('a community admin has no access to committees and groups of the admin realm', function (): void {
    TestLdap::superAdmin();
    actingAsAdmin(newCommunity());

    $this->get(route('committees.list', 'admin'))->assertForbidden();
    $this->get(route('committees.new', 'admin'))->assertForbidden();
    $this->get(route('realms.groups', 'admin'))->assertForbidden();
});

test('missing branches are created with the first committee and group', function (): void {
    $community = newCommunity();
    foreach (['Groups', 'Committees'] as $branch) {
        OrganizationalUnit::findOrFail("ou=$branch,".$community->getDn())->delete();
    }
    actingAsAdmin($community);

    $this->get(route('committees.list', $community->getShortCode()))->assertOk();
    $this->get(route('realms.groups', $community->getShortCode()))->assertOk();
    Livewire::test(NewCommittee::class, ['realm' => $community])
        ->set('ou', 'ops')->set('description', 'Operations')->call('save')->assertHasNoErrors();
    Livewire::test(NewGroup::class, ['realm' => $community])
        ->set('cn', 'ops')->set('name', 'Operations')->call('save')->assertHasNoErrors();

    expect(Committee::findByName($community->getShortCode(), 'ops'))->not->toBeNull()
        ->and(Group::find(Group::dnFrom($community->getShortCode(), 'ops')))->not->toBeNull();
});
