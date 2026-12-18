<?php

use App\Ldap\Committee;
use App\Livewire\Committee\EditCommittee;
use App\Livewire\Committee\ListCommitteesTree;
use App\Livewire\Committee\NewCommittee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\TestLdap;

/**
 * A committee moderator can act like a general moderator for roles and role
 * memberships within the committee they were assigned to (plus its
 * descendants) - see App\Ldap\Committee::hasModerator() and the
 * CommunityModerator middleware, which resolves the {ou} route parameter
 * into a committee-scoped check for those actions. They may also edit it,
 * create and delete sub-committees below it, but not create top-level
 * committees - see CommitteePolicy.
 */
uses(RefreshDatabase::class);

test('a committee moderator can edit their own committee', function (): void {
    $community = newCommunity();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    $moderator = TestLdap::committeeModerator($committee, $community);

    $this->actingAs($moderator)
        ->get(route('committees.edit', ['realm' => $community->getShortCode(), 'ou' => 'fsr']))
        ->assertStatus(200);

    Livewire::test(EditCommittee::class, ['realm' => $community, 'ou' => 'fsr'])
        ->set('description', 'Fachschaftsrat neu')
        ->call('save')
        ->assertHasNoErrors();

    expect(Committee::findByName($community->getShortCode(), 'fsr')?->getFirstAttribute('description'))->toBe('Fachschaftsrat neu');
});

test('a committee moderator can edit a descendant committee', function (): void {
    $community = newCommunity();
    $parent = TestLdap::makeCommittee($community, 'parent');
    $child = TestLdap::makeCommittee($community, 'child', parentDn: $parent->getDn());
    $moderator = TestLdap::committeeModerator($parent, $community);

    $this->actingAs($moderator)
        ->get(route('committees.edit', ['realm' => $community->getShortCode(), 'ou' => 'child']))
        ->assertStatus(200);
});

test('a committee moderator cannot edit their committee\'s parent or an unrelated committee', function (): void {
    $community = newCommunity();
    $parent = TestLdap::makeCommittee($community, 'parent');
    $child = TestLdap::makeCommittee($community, 'child', parentDn: $parent->getDn());
    TestLdap::makeCommittee($community, 'other');
    $this->actingAs(TestLdap::committeeModerator($child, $community));

    foreach (['parent', 'other'] as $ou) {
        $this->get(route('committees.edit', ['realm' => $community->getShortCode(), 'ou' => $ou]))->assertStatus(403);
    }
});

test('a committee moderator can open the new committee form', function (): void {
    $community = newCommunity();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    $moderator = TestLdap::committeeModerator($committee, $community);

    $this->actingAs($moderator)
        ->get(route('committees.new', ['realm' => $community->getShortCode(), 'parent' => 'fsr']))
        ->assertStatus(200);
});

test('a plain community member cannot open the new committee form', function (): void {
    $community = newCommunity();
    TestLdap::makeCommittee($community, 'fsr');

    $this->actingAs(TestLdap::member($community))
        ->get(route('committees.new', ['realm' => $community->getShortCode()]))
        ->assertStatus(403);
});

test('a committee moderator can create a sub-committee below a descendant of their committee', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $parent = TestLdap::makeCommittee($community, 'parent');
    $child = TestLdap::makeCommittee($community, 'child', parentDn: $parent->getDn());
    $this->actingAs(TestLdap::committeeModerator($parent, $community));

    Livewire::test(NewCommittee::class, ['realm' => $community])
        ->set('ou', 'sub')
        ->set('description', 'Unterausschuss')
        ->set('parent_dn', $child->getDn())
        ->call('save')
        ->assertHasNoErrors();

    expect(Committee::findByName($uid, 'sub')?->getDn())->toEndWith(','.$child->getDn());
});

test('a committee moderator cannot create a top-level committee', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    $this->actingAs(TestLdap::committeeModerator($committee, $community));

    Livewire::test(NewCommittee::class, ['realm' => $community])
        ->set('ou', 'top')
        ->set('description', 'Top')
        ->set('parent_dn', '')
        ->call('save')
        ->assertHasErrors('parent_dn');

    expect(Committee::findByName($uid, 'top'))->toBeNull();
});

test('a committee moderator cannot create a sub-committee below an unrelated committee', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $committeeA = TestLdap::makeCommittee($community, 'committee-a');
    $committeeB = TestLdap::makeCommittee($community, 'committee-b');
    $this->actingAs(TestLdap::committeeModerator($committeeA, $community));

    Livewire::test(NewCommittee::class, ['realm' => $community])
        ->assertDontSee('Committee committee-b')
        ->set('ou', 'sub')
        ->set('description', 'Unterausschuss')
        ->set('parent_dn', $committeeB->getDn())
        ->call('save')
        ->assertForbidden();

    expect(Committee::findByName($uid, 'sub'))->toBeNull();
});

test('a committee moderator can delete a sub-committee of their committee', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $parent = TestLdap::makeCommittee($community, 'parent');
    $child = TestLdap::makeCommittee($community, 'child', parentDn: $parent->getDn());
    $this->actingAs(TestLdap::committeeModerator($parent, $community));

    Livewire::test(ListCommitteesTree::class, ['realm' => $community])
        ->call('confirmDeleteCommittee', $child->getDn())
        ->set('deleteConfirmText', 'child')
        ->call('deleteCommittee');

    expect(Committee::findByName($uid, 'child'))->toBeNull();
});

test('a committee moderator cannot delete their own committee', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    $this->actingAs(TestLdap::committeeModerator($committee, $community));

    Livewire::test(ListCommitteesTree::class, ['realm' => $community])
        ->call('confirmDeleteCommittee', $committee->getDn())
        ->assertForbidden();

    expect(Committee::findByName($uid, 'fsr'))->not->toBeNull();
});

test('a community moderator can still edit and create committees', function (): void {
    $community = newCommunity();
    TestLdap::makeCommittee($community, 'fsr');
    actingAsModerator($community);

    $this->get(route('committees.edit', ['realm' => $community->getShortCode(), 'ou' => 'fsr']))
        ->assertStatus(200);
    $this->get(route('committees.new', ['realm' => $community->getShortCode()]))
        ->assertStatus(200);
});

test('a plain community member cannot edit any committee', function (): void {
    $community = newCommunity();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    $member = TestLdap::member($community);

    $this->actingAs($member)
        ->get(route('committees.edit', ['realm' => $community->getShortCode(), 'ou' => 'fsr']))
        ->assertStatus(403);
});

test('a committee moderator can create a new role in their own committee', function (): void {
    $community = newCommunity();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    $moderator = TestLdap::committeeModerator($committee, $community);

    $this->actingAs($moderator)
        ->get(route('committees.roles.new', ['realm' => $community->getShortCode(), 'ou' => 'fsr']))
        ->assertStatus(200);
});

test('a committee moderator can create a new role in a descendant committee', function (): void {
    $community = newCommunity();
    $parent = TestLdap::makeCommittee($community, 'parent');
    $child = TestLdap::makeCommittee($community, 'child', parentDn: $parent->getDn());
    $moderator = TestLdap::committeeModerator($parent, $community);

    $this->actingAs($moderator)
        ->get(route('committees.roles.new', ['realm' => $community->getShortCode(), 'ou' => 'child']))
        ->assertStatus(200);
});

test('a committee moderator cannot create a role in an unrelated committee', function (): void {
    $community = newCommunity();
    $committeeA = TestLdap::makeCommittee($community, 'committee-a');
    $committeeB = TestLdap::makeCommittee($community, 'committee-b');
    $moderator = TestLdap::committeeModerator($committeeA, $community);

    $this->actingAs($moderator)
        ->get(route('committees.roles.new', ['realm' => $community->getShortCode(), 'ou' => 'committee-b']))
        ->assertStatus(403);
});

test('a committee moderator cannot create a role in their committee\'s own parent', function (): void {
    $community = newCommunity();
    $parent = TestLdap::makeCommittee($community, 'parent');
    $child = TestLdap::makeCommittee($community, 'child', parentDn: $parent->getDn());
    $moderator = TestLdap::committeeModerator($child, $community);

    $this->actingAs($moderator)
        ->get(route('committees.roles.new', ['realm' => $community->getShortCode(), 'ou' => 'parent']))
        ->assertStatus(403);
});

test('a committee moderator does not gain community-wide tools access', function (): void {
    $community = newCommunity();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    $moderator = TestLdap::committeeModerator($committee, $community);

    $this->actingAs($moderator)
        ->get(route('tools.dashboard', ['realm' => $community->getShortCode()]))
        ->assertStatus(403);
});

test('a committee moderator cannot add or remove community-wide moderators', function (): void {
    $community = newCommunity();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    $moderator = TestLdap::committeeModerator($committee, $community);

    $this->actingAs($moderator)
        ->get(route('realms.mods.new', ['realm' => $community->getShortCode()]))
        ->assertStatus(403);
});
