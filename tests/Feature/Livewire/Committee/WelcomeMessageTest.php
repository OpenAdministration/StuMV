<?php

use App\Livewire\Committee\AddUserToRole;
use App\Livewire\Committee\EditWelcomeMessage;
use App\Livewire\Committee\ListCommitteesTree;
use App\Models\ActivityLog;
use App\Models\CommitteeWelcomeMessage;
use App\Notifications\CommitteeWelcome;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Support\TestLdap;

uses(RefreshDatabase::class);

test('a committee moderator can set the welcome message', function (): void {
    $community = newCommunity();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    $this->actingAs(TestLdap::committeeModerator($committee, $community));

    $this->get(route('committees.welcome-message', ['realm' => $community->getShortCode(), 'ou' => 'fsr']))->assertOk();

    Livewire::test(EditWelcomeMessage::class, ['realm' => $community, 'ou' => 'fsr'])
        ->set('enabled', true)
        ->set('message', '<p>Willkommen!</p><p>Sitzung ist <strong>dienstags</strong>.</p><script>alert(1)</script>')
        ->call('save')
        ->assertHasNoErrors();

    $welcome = CommitteeWelcomeMessage::forCommittee($committee->getDn());
    expect($welcome?->message)->toBe('<p>Willkommen!</p><p>Sitzung ist <strong>dienstags</strong>.</p>')
        ->and($welcome?->enabled)->toBeTrue()
        ->and(ActivityLog::sole()->action)->toBe('committee.welcome_message_updated');
});

test('switching sending on requires a message', function (): void {
    $community = newCommunity();
    TestLdap::makeCommittee($community, 'fsr');
    actingAsModerator($community);

    Livewire::test(EditWelcomeMessage::class, ['realm' => $community, 'ou' => 'fsr'])
        ->set('enabled', true)
        ->call('save')
        ->assertHasErrors('message');

    expect(CommitteeWelcomeMessage::count())->toBe(0);
});

test('switching sending off keeps the message', function (): void {
    $community = newCommunity();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    CommitteeWelcomeMessage::create(['realm' => $community->getShortCode(), 'committee_dn' => $committee->getDn(), 'enabled' => true, 'message' => 'Hallo']);
    actingAsModerator($community);

    Livewire::test(EditWelcomeMessage::class, ['realm' => $community, 'ou' => 'fsr'])
        ->assertSet('enabled', true)
        ->set('enabled', false)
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

    Livewire::test(EditWelcomeMessage::class, ['realm' => $community, 'ou' => 'fsr'])
        ->assertSet('message', 'Hallo')
        ->set('message', '  ')
        ->call('save');

    expect(CommitteeWelcomeMessage::count())->toBe(0);
});

test('a plain member cannot edit the welcome message', function (): void {
    $community = newCommunity();
    TestLdap::makeCommittee($community, 'fsr');
    $this->actingAs(TestLdap::member($community));

    $this->get(route('committees.welcome-message', ['realm' => $community->getShortCode(), 'ou' => 'fsr']))->assertForbidden();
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
