<?php

use App\Livewire\Committee\ListCommitteeModerators;
use App\Livewire\Committee\NewCommitteeModerator;
use App\Models\ActivityLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LdapRecord\Models\OpenLDAP\Group;
use Livewire\Livewire;
use Tests\Support\TestLdap;

/**
 * Who moderates a committee is visible to any community member (matching
 * Realm\ListModerators at the community level) - only adding/removing
 * moderators is restricted to those who already moderate the committee (or
 * an ancestor of it), see ListCommitteeModerators::deletePrepare()/
 * deleteCommit() and NewCommitteeModerator.
 */
uses(RefreshDatabase::class);

test('a committee moderator can add another moderator to their committee', function (): void {
    $community = newCommunity();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    $moderator = TestLdap::committeeModerator($committee, $community);
    $newMod = TestLdap::member($community);
    $this->actingAs($moderator);

    Livewire::test(NewCommitteeModerator::class, ['realm' => $community, 'ou' => 'fsr'])
        ->set('dn', [$newMod->ldap()->getDn()])
        ->call('save');

    expect($committee->moderatorsGroup()->members()->contains($newMod->ldap()))->toBeTrue();

    $log = ActivityLog::sole();
    expect($log->action)->toBe('committee_moderator.added')
        ->and($log->realm)->toBe($community->getShortCode())
        ->and($log->subject_id)->toBe($newMod->uid)
        ->and($log->details)->toBe([
            'committee' => $committee->getDn(),
            'committee_label' => $committee->getFirstAttribute('description'),
        ]);
});

test('a member of another realm cannot become a committee moderator', function (): void {
    $community = newCommunity();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    $this->actingAs(TestLdap::committeeModerator($committee, $community));
    $foreign = TestLdap::member(newCommunity());

    Livewire::test(NewCommitteeModerator::class, ['realm' => $community, 'ou' => 'fsr'])
        ->set('dn', [$foreign->ldap()->getDn()])
        ->call('save')
        ->assertNotFound();

    expect($committee->moderatorsGroup()->members()->contains($foreign->ldap()))->toBeFalse();
});

test('a plain member can view a committee\'s moderators but cannot add one', function (): void {
    $community = newCommunity();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    $moderator = TestLdap::committeeModerator($committee, $community);
    $member = TestLdap::member($community);
    $this->actingAs($member);

    Livewire::test(ListCommitteeModerators::class, ['realm' => $community, 'ou' => 'fsr'])
        ->call('loadModerators')
        ->assertOk()
        ->assertSee($moderator->full_name);

    Livewire::test(NewCommitteeModerator::class, ['realm' => $community, 'ou' => 'fsr'])
        ->assertForbidden();
});

test('a plain member cannot remove a committee moderator', function (): void {
    $community = newCommunity();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    $target = TestLdap::committeeModerator($committee, $community);
    $member = TestLdap::member($community);
    $this->actingAs($member);

    Livewire::test(ListCommitteeModerators::class, ['realm' => $community, 'ou' => 'fsr'])
        ->call('loadModerators')
        ->call('deletePrepare', $target->username)
        ->assertForbidden();
});

test('a committee moderator of a different committee can view but not manage this one\'s moderators', function (): void {
    $community = newCommunity();
    $committeeA = TestLdap::makeCommittee($community, 'committee-a');
    $committeeB = TestLdap::makeCommittee($community, 'committee-b');
    $moderatorA = TestLdap::committeeModerator($committeeA, $community);
    $targetB = TestLdap::committeeModerator($committeeB, $community);
    $this->actingAs($moderatorA);

    Livewire::test(ListCommitteeModerators::class, ['realm' => $community, 'ou' => 'committee-b'])
        ->call('loadModerators')
        ->assertOk()
        ->assertSee($targetB->full_name)
        ->call('deletePrepare', $targetB->username)
        ->assertForbidden();
});

test('deletePrepare shows the confirmation modal', function (): void {
    $community = newCommunity();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    $actor = TestLdap::committeeModerator($committee, $community);
    $target = TestLdap::committeeModerator($committee, $community);
    $this->actingAs($actor);

    Livewire::test(ListCommitteeModerators::class, ['realm' => $community, 'ou' => 'fsr'])
        ->call('loadModerators')
        ->call('deletePrepare', $target->username)
        ->assertDispatched('modal-show', name: 'delete')
        ->assertSet('deleteModeratorUsername', $target->username);
});

test('deleteCommit removes the moderator and closes the modal', function (): void {
    $community = newCommunity();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    $actor = TestLdap::committeeModerator($committee, $community);
    $target = TestLdap::committeeModerator($committee, $community);
    $this->actingAs($actor);

    Livewire::test(ListCommitteeModerators::class, ['realm' => $community, 'ou' => 'fsr'])
        ->call('loadModerators')
        ->call('deletePrepare', $target->username)
        ->call('deleteCommit')
        ->assertDispatched('modal-close', name: 'delete');

    $ldapUser = TestLdap::findByUsername($target->username);
    expect($committee->moderatorsGroup()->members()->contains($ldapUser))->toBeFalse()
        ->and(ActivityLog::sole()->only(['action', 'subject_id']))->toBe(['action' => 'committee_moderator.removed', 'subject_id' => $target->uid]);
});

test('a moderator can remove themselves without the page crashing on re-render', function (): void {
    $community = newCommunity();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    $moderator = TestLdap::committeeModerator($committee, $community);
    $this->actingAs($moderator);

    Livewire::test(ListCommitteeModerators::class, ['realm' => $community, 'ou' => 'fsr'])
        ->call('loadModerators')
        ->call('deletePrepare', $moderator->username)
        ->call('deleteCommit')
        ->assertOk()
        ->assertDispatched('modal-close', name: 'delete');

    $ldapUser = TestLdap::findByUsername($moderator->username);
    expect($committee->moderatorsGroup()->members()->contains($ldapUser))->toBeFalse();
});

test('an LDAP failure while adding a committee moderator is shown as an error', function (): void {
    $community = newCommunity();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    $this->actingAs(TestLdap::committeeModerator($committee, $community));
    $newMod = TestLdap::member($community);
    failLdapWrites(Group::class);

    Livewire::test(NewCommitteeModerator::class, ['realm' => $community, 'ou' => 'fsr'])
        ->set('dn', [$newMod->ldap()->getDn()])
        ->call('save')
        ->assertHasErrors('dn');

    expect(ActivityLog::count())->toBe(0);
});

test('deletePrepare ignores someone who is no moderator of the committee', function (): void {
    $community = newCommunity();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    $this->actingAs(TestLdap::committeeModerator($committee, $community));
    $member = TestLdap::member($community);

    Livewire::test(ListCommitteeModerators::class, ['realm' => $community, 'ou' => 'fsr'])
        ->call('deletePrepare', $member->username)
        ->assertNotDispatched('modal-show')
        ->assertSet('deleteModeratorUsername', '');
});

test('a realm admin cannot add a committee moderator, only moderators can', function (): void {
    $community = newCommunity();
    TestLdap::makeCommittee($community, 'fsr');
    actingAsAdmin($community);

    Livewire::test(NewCommitteeModerator::class, ['realm' => $community, 'ou' => 'fsr'])
        ->assertForbidden();
});
