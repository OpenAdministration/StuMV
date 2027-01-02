<?php

use App\Livewire\Committee\AddUserToRole;
use App\Livewire\Committee\EditCommittee;
use App\Livewire\Committee\ListCommitteesTree;
use App\Models\ActivityLog;
use App\Models\CommitteeWelcomeMessage;
use App\Models\RoleMembership;
use App\Notifications\CommitteeWelcome;
use App\Support\Sync\RoleMembershipLdapSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Support\TestLdap;

uses(RefreshDatabase::class);

test('a community moderator sets the welcome message on the committee edit page', function (): void {
    $community = newCommunity();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    actingAsModerator($community);

    $this->get(route('committees.edit', ['realm' => $community->getShortCode(), 'ou' => 'fsr']))
        ->assertOk()
        ->assertSee(__('committees.welcome_message_enabled'));

    Livewire::test(EditCommittee::class, ['realm' => $community, 'ou' => 'fsr'])
        ->set('welcome_enabled', true)
        ->set('welcome_message', '<p>Willkommen!</p><p>Sitzung ist <strong>dienstags</strong>.</p><script>alert(1)</script>')
        ->call('save')
        ->assertHasNoErrors();

    $welcome = CommitteeWelcomeMessage::forCommittee($committee->getDn());
    expect($welcome?->message)->toBe('<p>Willkommen!</p><p>Sitzung ist <strong>dienstags</strong>.</p>')
        ->and($welcome?->enabled)->toBeTrue()
        ->and(ActivityLog::where('action', 'committee.welcome_message_updated')->count())->toBe(1);
});

test('switching sending on requires a message', function (): void {
    $community = newCommunity();
    TestLdap::makeCommittee($community, 'fsr');
    actingAsModerator($community);

    Livewire::test(EditCommittee::class, ['realm' => $community, 'ou' => 'fsr'])
        ->set('welcome_enabled', true)
        ->set('welcome_message', '<p></p>')
        ->call('save')
        ->assertHasErrors('welcome_message');

    expect(CommitteeWelcomeMessage::count())->toBe(0);
});

test('switching sending off keeps the message', function (): void {
    $community = newCommunity();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    CommitteeWelcomeMessage::create(['realm' => $community->getShortCode(), 'committee_dn' => $committee->getDn(), 'enabled' => true, 'message' => 'Hallo']);
    actingAsModerator($community);

    Livewire::test(EditCommittee::class, ['realm' => $community, 'ou' => 'fsr'])
        ->assertSet('welcome_enabled', true)
        ->set('welcome_enabled', false)
        ->call('save')
        ->assertHasNoErrors();

    $welcome = CommitteeWelcomeMessage::sole();
    expect($welcome->enabled)->toBeFalse()
        ->and($welcome->message)->toBe('Hallo');
});

test('an emptied welcome message is removed', function (): void {
    $community = newCommunity();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    CommitteeWelcomeMessage::create(['realm' => $community->getShortCode(), 'committee_dn' => $committee->getDn(), 'message' => 'Hallo']);
    actingAsModerator($community);

    Livewire::test(EditCommittee::class, ['realm' => $community, 'ou' => 'fsr'])
        ->assertSet('welcome_message', 'Hallo')
        ->set('welcome_message', '<p></p>')
        ->call('save');

    expect(CommitteeWelcomeMessage::count())->toBe(0);
});

test('a new member of one of the committee\'s roles gets the welcome message', function (): void {
    Notification::fake();
    $community = newCommunity();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    TestLdap::makeRole($committee, 'mitglied');
    CommitteeWelcomeMessage::create(['realm' => $community->getShortCode(), 'committee_dn' => $committee->getDn(), 'enabled' => true, 'message' => 'Sitzung ist dienstags.']);
    $member = TestLdap::member($community);
    actingAsModerator($community);

    Livewire::test(AddUserToRole::class, ['realm' => $community, 'ou' => 'fsr', 'cn' => 'mitglied'])
        ->set('usernames', [$member->username])
        ->set('start_date', today()->format('Y-m-d'))
        ->call('save')
        ->assertHasNoErrors();

    Notification::assertSentOnDemand(
        CommitteeWelcome::class,
        fn (CommitteeWelcome $notification, array $channels, AnonymousNotifiable $notifiable): bool => $notification->message === 'Sitzung ist dienstags.'
            && $notifiable->routes['mail'] === $member->username.'@example.test',
    );
});

test('no mail is sent to someone who currently holds another role in the committee', function (): void {
    Notification::fake();
    $community = newCommunity();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    TestLdap::makeRole($committee, 'mitglied');
    TestLdap::makeRole($committee, 'kasse');
    $member = TestLdap::member($community);
    resolve(RoleMembershipLdapSync::class)->sync(RoleMembership::create(['realm' => $community->getShortCode(), 'username' => $member->username, 'committee_dn' => $committee->getDn(), 'role_cn' => 'mitglied', 'from' => today()->subYear()]));
    CommitteeWelcomeMessage::create(['realm' => $community->getShortCode(), 'committee_dn' => $committee->getDn(), 'enabled' => true, 'message' => 'Hallo']);
    actingAsModerator($community);

    Livewire::test(AddUserToRole::class, ['realm' => $community, 'ou' => 'fsr', 'cn' => 'kasse'])
        ->set('usernames', [$member->username])
        ->set('start_date', today()->format('Y-m-d'))
        ->call('save')
        ->assertHasNoErrors();

    Notification::assertNothingSent();
});

test('a former member of the committee gets the welcome message again', function (): void {
    Notification::fake();
    $community = newCommunity();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    TestLdap::makeRole($committee, 'mitglied');
    TestLdap::makeRole($committee, 'kasse');
    CommitteeWelcomeMessage::create(['realm' => $community->getShortCode(), 'committee_dn' => $committee->getDn(), 'enabled' => true, 'message' => 'Hallo']);
    $member = TestLdap::member($community);
    RoleMembership::create(['realm' => $community->getShortCode(), 'username' => $member->username, 'committee_dn' => $committee->getDn(), 'role_cn' => 'mitglied', 'from' => today()->subYears(2), 'until' => today()->subYear()]);
    actingAsModerator($community);

    Livewire::test(AddUserToRole::class, ['realm' => $community, 'ou' => 'fsr', 'cn' => 'kasse'])
        ->set('usernames', [$member->username])
        ->set('start_date', today()->format('Y-m-d'))
        ->call('save')
        ->assertHasNoErrors();

    Notification::assertSentOnDemandTimes(CommitteeWelcome::class, 1);
});

test('a membership starting later is welcomed when the nightly sync adds it to LDAP', function (): void {
    Notification::fake();
    $community = newCommunity();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    TestLdap::makeRole($committee, 'mitglied');
    CommitteeWelcomeMessage::create(['realm' => $community->getShortCode(), 'committee_dn' => $committee->getDn(), 'enabled' => true, 'message' => 'Hallo']);
    $member = TestLdap::member($community);
    actingAsModerator($community);

    Livewire::test(AddUserToRole::class, ['realm' => $community, 'ou' => 'fsr', 'cn' => 'mitglied'])
        ->set('usernames', [$member->username])
        ->set('start_date', today()->addDay()->format('Y-m-d'))
        ->call('save')
        ->assertHasNoErrors();
    $this->artisan('ldap:sync-roles', ['community' => $community->getShortCode()])->assertSuccessful();
    Notification::assertNothingSent();

    $this->travel(1)->days();
    $this->artisan('ldap:sync-roles', ['community' => $community->getShortCode()])->assertSuccessful();
    $this->artisan('ldap:sync-roles', ['community' => $community->getShortCode()])->assertSuccessful();

    Notification::assertSentOnDemandTimes(CommitteeWelcome::class, 1);
});

test('roles of one committee taking effect together send one mail', function (): void {
    Notification::fake();
    $community = newCommunity();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    TestLdap::makeRole($committee, 'mitglied');
    TestLdap::makeRole($committee, 'kasse');
    CommitteeWelcomeMessage::create(['realm' => $community->getShortCode(), 'committee_dn' => $committee->getDn(), 'enabled' => true, 'message' => 'Hallo']);
    $member = TestLdap::member($community);
    foreach (['mitglied', 'kasse'] as $role) {
        RoleMembership::create(['realm' => $community->getShortCode(), 'username' => $member->username, 'committee_dn' => $committee->getDn(), 'role_cn' => $role, 'from' => today()]);
    }

    $this->artisan('ldap:sync-roles', ['community' => $community->getShortCode()])->assertSuccessful();

    Notification::assertSentOnDemandTimes(CommitteeWelcome::class, 1);
});

test('no mail is sent while the welcome message is switched off', function (): void {
    Notification::fake();
    $community = newCommunity();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    TestLdap::makeRole($committee, 'mitglied');
    CommitteeWelcomeMessage::create(['realm' => $community->getShortCode(), 'committee_dn' => $committee->getDn(), 'enabled' => false, 'message' => 'Hallo']);
    $member = TestLdap::member($community);
    actingAsModerator($community);

    Livewire::test(AddUserToRole::class, ['realm' => $community, 'ou' => 'fsr', 'cn' => 'mitglied'])
        ->set('usernames', [$member->username])
        ->set('start_date', today()->format('Y-m-d'))
        ->call('save')
        ->assertHasNoErrors();

    Notification::assertNothingSent();
});

test('no mail is sent without a welcome message, nor for roles of a sub-committee', function (): void {
    Notification::fake();
    $community = newCommunity();
    $parent = TestLdap::makeCommittee($community, 'parent');
    $child = TestLdap::makeCommittee($community, 'child', parentDn: $parent->getDn());
    TestLdap::makeRole($child, 'mitglied');
    CommitteeWelcomeMessage::create(['realm' => $community->getShortCode(), 'committee_dn' => $parent->getDn(), 'enabled' => true, 'message' => 'Hallo']);
    $member = TestLdap::member($community);
    actingAsModerator($community);

    Livewire::test(AddUserToRole::class, ['realm' => $community, 'ou' => 'child', 'cn' => 'mitglied'])
        ->set('usernames', [$member->username])
        ->set('start_date', today()->format('Y-m-d'))
        ->call('save')
        ->assertHasNoErrors();

    Notification::assertNothingSent();
});

test('deleting a committee removes its and its sub-committees\' welcome messages', function (): void {
    $community = newCommunity();
    $parent = TestLdap::makeCommittee($community, 'parent');
    $child = TestLdap::makeCommittee($community, 'child', parentDn: $parent->getDn());
    $other = TestLdap::makeCommittee($community, 'other');
    foreach ([$parent, $child, $other] as $committee) {
        CommitteeWelcomeMessage::create(['realm' => $community->getShortCode(), 'committee_dn' => $committee->getDn(), 'message' => 'Hallo']);
    }
    actingAsModerator($community);

    Livewire::test(ListCommitteesTree::class, ['realm' => $community])
        ->call('confirmDeleteCommittee', $parent->getDn())
        ->set('deleteConfirmText', 'parent')
        ->call('deleteCommittee');

    expect(CommitteeWelcomeMessage::pluck('committee_dn')->all())->toBe([$other->getDn()]);
});

test('the welcome mail names committee and role and contains the formatted message', function (): void {
    $mail = new CommitteeWelcome('Jane', 'Fachschaftsrat', 'Mitglied', '<p>Erste <strong>Zeile</strong></p><ul><li>Punkt</li></ul><img src=x onerror=alert(1)>')
        ->toMail(new AnonymousNotifiable);
    // without the inlined CSS
    $html = (string) preg_replace('/ style="[^"]*"/', '', (string) $mail->render());

    expect($mail->subject)->toBe(__('committees.welcome_mail_subject', ['committee' => 'Fachschaftsrat']))
        ->and($html)->toContain('<strong>Fachschaftsrat</strong>')
        ->and($html)->toContain('Erste <strong>Zeile</strong>')
        ->and($html)->toContain('<li>Punkt</li>')
        ->and($html)->not->toContain('src="x"')
        ->and($html)->not->toContain('onerror');
});
