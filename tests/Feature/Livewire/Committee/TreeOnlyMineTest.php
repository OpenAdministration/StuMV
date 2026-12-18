<?php

use App\Ldap\Committee;
use App\Livewire\Committee\ListCommitteesTree;
use App\Models\RoleMembership;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\TestLdap;

uses(RefreshDatabase::class);

function joinCommittee(User $user, Committee $committee, ?Carbon $until = null): void
{
    TestLdap::makeRole($committee, 'mitglied');
    RoleMembership::create([
        'role_cn' => 'mitglied',
        'committee_dn' => $committee->getDn(),
        'username' => $user->username,
        'realm' => $user->realm,
        'from' => today()->subMonth(),
        'until' => $until,
    ]);
}

test('only mine shows just the user\'s committees and their ancestors, collapsed', function (): void {
    $community = newCommunity();
    $parent = TestLdap::makeCommittee($community, 'parent');
    $child = TestLdap::makeCommittee($community, 'child', parentDn: $parent->getDn());
    TestLdap::makeCommittee($community, 'grandchild', parentDn: $child->getDn());
    TestLdap::makeCommittee($community, 'sibling', parentDn: $parent->getDn());
    TestLdap::makeCommittee($community, 'other');
    $member = TestLdap::member($community);
    joinCommittee($member, $child);
    $this->actingAs($member);

    Livewire::test(ListCommitteesTree::class, ['realm' => $community])
        ->call('loadCommittees')
        ->assertSee('Committee other')
        ->set('showOnlyMine', true)
        ->assertSee('Committee parent')
        ->assertDontSee('Committee child')
        ->assertDontSee('Committee other')
        ->call('toggleChildren', $parent->getDn())
        ->assertSee('Committee child')
        ->assertDontSee('Committee sibling')
        ->assertDontSee('Committee grandchild')
        ->assertDontSeeHtml("toggleChildren('{$child->getDn()}')");
});

test('only mine ignores ended memberships', function (): void {
    $community = newCommunity();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    $member = TestLdap::member($community);
    joinCommittee($member, $committee, until: today()->subDay());
    $this->actingAs($member);

    Livewire::test(ListCommitteesTree::class, ['realm' => $community])
        ->call('loadCommittees')
        ->set('showOnlyMine', true)
        ->assertDontSee('Committee fsr')
        ->assertSee(__('committees.no_committees_found'));
});
