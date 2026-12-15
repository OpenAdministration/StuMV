<?php

use App\Ldap\Committee;
use App\Ldap\Community;
use App\Ldap\Group;
use App\Livewire\Committee\ListCommitteesTree;
use App\Livewire\Committee\ListRoles;
use App\Livewire\Group\AddRoleToGroup;
use App\Livewire\Group\ListGroupMembers;
use App\Livewire\Group\ListRolesInGroup;
use App\Models\GroupMembership;
use App\Models\RoleMembership;
use App\Support\Sync\LdapSyncDiff;
use App\Support\Sync\RoleMembershipLdapSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\TestLdap;

uses(RefreshDatabase::class);

function wildcardMembership(Community $community, Committee $committee, string $roleCn, string $username): RoleMembership
{
    return RoleMembership::create([
        'realm' => $community->getShortCode(),
        'role_cn' => $roleCn,
        'committee_dn' => $committee->getDn(),
        'username' => $username,
        'from' => today()->subMonth(),
    ]);
}

/** @return array{0: Community, 1: Committee, 2: Committee, 3: Group} */
function wildcardSetup(): array
{
    $community = newCommunity();
    $parent = TestLdap::makeCommittee($community, 'fsr');
    $child = TestLdap::makeCommittee($community, 'ag', parentDn: $parent->getDn());
    TestLdap::makeRole($parent, 'mitglied');
    TestLdap::makeRole($child, 'leitung');
    $group = TestLdap::makeGroup($community, 'grp');

    return [$community, $parent, $child, $group];
}

test('a wildcard covers the roles of its committee, recursively also those below', function (): void {
    $parentDn = 'ou=fsr,ou=Committees,ou=x,dc=example';
    $all = new GroupMembership(['role_dn' => GroupMembership::wildcardDn($parentDn)]);
    $recursive = new GroupMembership(['role_dn' => GroupMembership::wildcardDn($parentDn), 'recursive' => true]);

    expect($all->isWildcard())->toBeTrue()
        ->and($all->committeeDn())->toBe($parentDn)
        ->and($all->coversRole($parentDn, 'mitglied'))->toBeTrue()
        ->and($all->coversRole('ou=ag,'.$parentDn, 'leitung'))->toBeFalse()
        ->and($recursive->coversRole('ou=ag,'.$parentDn, 'leitung'))->toBeTrue()
        ->and($recursive->coversRole('ou=fsr2,ou=Committees,ou=x,dc=example', 'mitglied'))->toBeFalse()
        ->and($recursive->coversRole('ou=ag,ou=fsr2,ou=Committees,ou=x,dc=example', 'mitglied'))->toBeFalse();
});

test('all roles of a committee can be assigned at once', function (string $scope, bool $recursive): void {
    [$community, $parent, , $group] = wildcardSetup();
    actingAsAdmin($community);

    Livewire::test(AddRoleToGroup::class, ['realm' => $community, 'cn' => 'grp'])
        ->set('selected_committee_dn', $parent->getDn())
        ->set('scope', $scope)
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('realms.groups.roles', ['realm' => $community->getShortCode(), 'cn' => 'grp']));

    $entry = GroupMembership::sole();
    expect($entry->group_dn)->toBe($group->getDn())
        ->and($entry->role_dn)->toBe('cn=*,'.$parent->getDn())
        ->and($entry->recursive)->toBe($recursive);
})->with([
    'all' => ['all', false],
    'recursive' => ['recursive', true],
]);

test('assigning all roles twice is refused, widening to the committees below is not', function (): void {
    [$community, $parent, , $group] = wildcardSetup();
    GroupMembership::create(['group_dn' => $group->getDn(), 'role_dn' => GroupMembership::wildcardDn($parent->getDn())]);
    actingAsAdmin($community);

    Livewire::test(AddRoleToGroup::class, ['realm' => $community, 'cn' => 'grp'])
        ->set('selected_committee_dn', $parent->getDn())
        ->set('scope', 'all')
        ->call('save')
        ->assertHasErrors('scope');

    Livewire::test(AddRoleToGroup::class, ['realm' => $community, 'cn' => 'grp'])
        ->set('selected_committee_dn', $parent->getDn())
        ->set('scope', 'recursive')
        ->call('save')
        ->assertHasNoErrors();

    expect(GroupMembership::sole()->recursive)->toBeTrue();
});

test('the group sync gives the group the members of every covered role', function (bool $recursive): void {
    [$community, $parent, $child, $group] = wildcardSetup();
    $parentMember = TestLdap::member($community);
    $childMember = TestLdap::member($community);
    wildcardMembership($community, $parent, 'mitglied', $parentMember->username);
    wildcardMembership($community, $child, 'leitung', $childMember->username);
    GroupMembership::create(['group_dn' => $group->getDn(), 'role_dn' => GroupMembership::wildcardDn($parent->getDn()), 'recursive' => $recursive]);

    $additions = collect(resolve(LdapSyncDiff::class)->groupChanges($community))->firstWhere('group', 'grp')['additions'];

    expect($additions)->toContain($parentMember->ldap()->getDn());
    $recursive
        ? expect($additions)->toContain($childMember->ldap()->getDn())
        : expect($additions)->not->toContain($childMember->ldap()->getDn());
})->with(['all' => false, 'recursive' => true]);

test('a new role membership is written to groups covering it by wildcard', function (): void {
    [$community, $parent, $child, $group] = wildcardSetup();
    GroupMembership::create(['group_dn' => $group->getDn(), 'role_dn' => GroupMembership::wildcardDn($parent->getDn()), 'recursive' => true]);
    $member = TestLdap::member($community);

    $membership = wildcardMembership($community, $child, 'leitung', $member->username);
    resolve(RoleMembershipLdapSync::class)->sync($membership);
    expect($group->fresh()->getAttribute('uniqueMember'))->toContain($member->ldap()->getDn());

    $membership->update(['until' => today()->subDay()]);
    resolve(RoleMembershipLdapSync::class)->sync($membership, wasCurrent: true);
    expect($group->fresh()->getAttribute('uniqueMember'))->not->toContain($member->ldap()->getDn());
});

test('the group pages list wildcard entries and their members', function (): void {
    [$community, $parent, $child, $group] = wildcardSetup();
    GroupMembership::create(['group_dn' => $group->getDn(), 'role_dn' => GroupMembership::wildcardDn($parent->getDn()), 'recursive' => true]);
    $member = TestLdap::member($community);
    wildcardMembership($community, $child, 'leitung', $member->username);
    actingAsAdmin($community);

    Livewire::test(ListRolesInGroup::class, ['realm' => $community, 'cn' => 'grp'])
        ->call('loadRoles')
        ->assertSee(__('groups.all_roles_recursive'))
        ->assertSee($parent->getFirstAttribute('description'));

    Livewire::test(ListGroupMembers::class, ['realm' => $community, 'cn' => 'grp'])
        ->assertSee($member->ldap()->getFirstAttribute('cn'));
});

test('deleting roles or committees covered by a wildcard warns about the groups', function (): void {
    [$community, $parent, $child, $group] = wildcardSetup();
    GroupMembership::create(['group_dn' => $group->getDn(), 'role_dn' => GroupMembership::wildcardDn($parent->getDn()), 'recursive' => true]);
    actingAsModerator($community);

    Livewire::test(ListRoles::class, ['realm' => $community, 'ou' => 'ag'])
        ->call('deletePrepare', 'leitung')
        ->assertSet('deleteRoleHasGroups', true);

    Livewire::test(ListCommitteesTree::class, ['realm' => $community])
        ->call('confirmDeleteCommittee', $child->getDn())
        ->assertSet('committeeToDeleteHasGroups', true);
});

test('deleting a committee removes the wildcards of it and the committees below', function (): void {
    [$community, $parent, $child, $group] = wildcardSetup();
    $other = TestLdap::makeCommittee($community, 'stura');
    GroupMembership::create(['group_dn' => $group->getDn(), 'role_dn' => GroupMembership::wildcardDn($child->getDn())]);
    GroupMembership::create(['group_dn' => $group->getDn(), 'role_dn' => GroupMembership::wildcardDn($other->getDn())]);
    actingAsModerator($community);

    Livewire::test(ListCommitteesTree::class, ['realm' => $community])
        ->call('confirmDeleteCommittee', $parent->getDn())
        ->set('deleteConfirmText', 'fsr')
        ->call('deleteCommittee');

    expect(GroupMembership::pluck('role_dn')->all())->toBe([GroupMembership::wildcardDn($other->getDn())]);
});

test('moving a committee moves the wildcards of it and the committees below', function (): void {
    [$community, $parent, $child, $group] = wildcardSetup();
    $target = TestLdap::makeCommittee($community, 'stura');
    GroupMembership::create(['group_dn' => $group->getDn(), 'role_dn' => GroupMembership::wildcardDn($parent->getDn())]);
    GroupMembership::create(['group_dn' => $group->getDn(), 'role_dn' => GroupMembership::wildcardDn($child->getDn()), 'recursive' => true]);

    $this->artisan('app:move-committee', [
        'community' => $community->getShortCode(),
        'committee' => 'fsr',
        'target-committee' => 'stura',
    ])->assertExitCode(0);

    $movedParentDn = 'ou=fsr,'.$target->getDn();
    expect(GroupMembership::pluck('role_dn')->sort()->values()->all())->toBe(collect([
        GroupMembership::wildcardDn($movedParentDn),
        GroupMembership::wildcardDn('ou=ag,'.$movedParentDn),
    ])->sort()->values()->all());
});
