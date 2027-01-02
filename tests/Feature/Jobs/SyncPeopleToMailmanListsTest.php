<?php

use App\Jobs\SyncPeopleToMailmanLists;
use App\Models\GroupMembership;
use App\Models\RoleMembership;
use App\Support\Accounts\RegistrationLock;
use App\Support\Mailman\MailmanClient;
use App\Support\Mailman\MailmanMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Tests\Support\TestLdap;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config(['services.mailman.api_url' => 'http://mailman.test/3.1']);
});

test('nothing is asked of Mailman without a mapped list, without people, or without known people', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $group = TestLdap::makeGroup($community, 'newsletter');
    Http::fake();

    dispatch_sync(new SyncPeopleToMailmanLists($uid, ['someone'], [$group->getDn()]));

    makeMailmanList(['realm' => $uid, 'mailman_list_id' => 'newsletter.lists.example.org'], [$group->getDn()]);
    dispatch_sync(new SyncPeopleToMailmanLists($uid, [], [$group->getDn()]));
    dispatch_sync(new SyncPeopleToMailmanLists($uid, ['nobody-here'], [$group->getDn()]));

    Http::assertNothingSent();
});

test('a roster that cannot be fetched is logged and the list is left alone', function (): void {
    $community = newCommunity();
    $group = TestLdap::makeGroup($community, 'newsletter');
    $member = TestLdap::member($community);
    makeMailmanList(['realm' => $community->getShortCode(), 'mailman_list_id' => 'newsletter.lists.example.org'], [$group->getDn()]);
    Http::fake(['*' => Http::response(status: 500)]);
    Log::spy();

    dispatch_sync(new SyncPeopleToMailmanLists($community->getShortCode(), [$member->username], [$group->getDn()]));

    Log::shouldHaveReceived('error')->with('Mailman roster fetch failed', Mockery::on(fn (array $context): bool => $context['list_id'] === 'newsletter.lists.example.org'));
    Http::assertNotSent(fn ($request): bool => $request->method() !== 'GET');
});

test('a new moderator gets the role and a failed change is logged', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    $boardRole = TestLdap::makeRole($committee, 'vorstand');
    $moderator = TestLdap::member($community);
    $members = TestLdap::makeGroup($community, 'newsletter');
    $board = TestLdap::makeGroup($community, 'board');
    GroupMembership::create(['group_dn' => $board->getDn(), 'role_dn' => $boardRole->getDn()]);
    RoleMembership::create(['realm' => $uid, 'role_cn' => 'vorstand', 'committee_dn' => $committee->getDn(), 'username' => $moderator->username, 'from' => today()->subMonth()]);
    makeMailmanList(['realm' => $uid, 'mailman_list_id' => 'newsletter.lists.example.org'], [$members->getDn()], [$board->getDn()]);
    $mail = $moderator->ldap()->getFirstAttribute('mail');
    Http::fake([
        'mailman.test/3.1/lists/newsletter.lists.example.org/roster/*' => Http::response(['entries' => []]),
        'mailman.test/3.1/members' => Http::response('', 400),
    ]);
    Log::spy();

    dispatch_sync(new SyncPeopleToMailmanLists($uid, [$moderator->username], [$board->getDn()]));

    Http::assertSent(fn ($request): bool => $request->url() === 'http://mailman.test/3.1/members'
        && $request['role'] === 'moderator'
        && $request['subscriber'] === $mail);
    Log::shouldHaveReceived('error')->with('Mailman people sync failed', Mockery::on(fn (array $context): bool => $context['role'] === 'moderator' && $context['email'] === $mail));
});

test('a Mailman client that throws is logged once for the whole list', function (): void {
    $community = newCommunity();
    $group = TestLdap::makeGroup($community, 'newsletter');
    $member = TestLdap::member($community);
    makeMailmanList(['realm' => $community->getShortCode(), 'mailman_list_id' => 'newsletter.lists.example.org'], [$group->getDn()]);
    $mailman = Mockery::mock(MailmanClient::class);
    $mailman->shouldReceive('listMembersMany')->andReturn(['newsletter.lists.example.org' => [new MailmanMember($member->ldap()->getFirstAttribute('mail'), 'x')]]);
    $mailman->shouldReceive('unsubscribe')->andThrow(new RuntimeException('Mailman is down'));
    app()->instance(MailmanClient::class, $mailman);
    Log::spy();

    dispatch_sync(new SyncPeopleToMailmanLists($community->getShortCode(), [$member->username], [$group->getDn()]));

    Log::shouldHaveReceived('error')->with('Mailman people sync failed', Mockery::on(fn (array $context): bool => $context['email'] === '*' && $context['exception'] === 'Mailman is down'));
});

test('a member locked by an admin or unverified is taken off every list unless kept, though still in its groups', function (?string $lock, bool $verified, bool $kept, bool $removed): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    $role = TestLdap::makeRole($committee, 'mitglied');
    $member = TestLdap::member($community);
    $group = TestLdap::makeGroup($community, 'newsletter');
    GroupMembership::create(['group_dn' => $group->getDn(), 'role_dn' => $role->getDn()]);
    RoleMembership::create(['realm' => $uid, 'role_cn' => 'mitglied', 'committee_dn' => $committee->getDn(), 'username' => $member->username, 'from' => today()->subMonth()]);
    makeMailmanList(['realm' => $uid, 'mailman_list_id' => 'newsletter.lists.example.org'], [$group->getDn()]);
    $ldap = TestLdap::findByUsername($member->username);
    $mail = $ldap->getFirstAttribute('mail');
    if ($lock !== null) {
        $ldap->setAttribute('pwdAccountLockedTime', $lock);
        $ldap->save();
    }
    $member->forceFill(['keep_on_lists_when_locked' => $kept, 'email_verified_at' => $verified ? now() : null])->save();

    $mailman = Mockery::mock(MailmanClient::class);
    $mailman->shouldReceive('listMembersMany')->andReturn(['newsletter.lists.example.org' => [new MailmanMember($mail, 'x')]]);
    $mailman->shouldReceive('subscribe')->andReturn([]);
    $mailman->shouldReceive('removeRole')->andReturn([]);
    $mailman->shouldReceive('addRole')->andReturn([]);
    $mailman->shouldReceive('unsubscribe')->once()
        ->withArgs(fn (string $list, array $removals): bool => $list === 'newsletter.lists.example.org' && array_map(fn (MailmanMember $m): string => $m->email, $removals) === ($removed ? [$mail] : []))
        ->andReturn([]);
    app()->instance(MailmanClient::class, $mailman);

    dispatch_sync(SyncPeopleToMailmanLists::onAllLists($uid, $member->username));
})->with([
    'locked by an admin' => [RegistrationLock::ADMIN_LOCK, true, false, true],
    'locked by an admin but kept' => [RegistrationLock::ADMIN_LOCK, true, true, false],
    'any other lock' => ['20260101000000Z', true, false, false],
    'unverified' => [null, false, false, true],
    'unverified registration' => ['20260101000000Z', false, false, true],
    'locked by an admin and unverified but kept' => [RegistrationLock::ADMIN_LOCK, false, true, false],
]);

test('confirming the email address puts the person on their lists right away', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    $role = TestLdap::makeRole($committee, 'mitglied');
    $member = TestLdap::member($community);
    $member->forceFill(['email_verified_at' => null])->save();
    $group = TestLdap::makeGroup($community, 'newsletter');
    GroupMembership::create(['group_dn' => $group->getDn(), 'role_dn' => $role->getDn()]);
    RoleMembership::create(['realm' => $uid, 'role_cn' => 'mitglied', 'committee_dn' => $committee->getDn(), 'username' => $member->username, 'from' => today()->subMonth()]);
    makeMailmanList(['realm' => $uid, 'mailman_list_id' => 'newsletter.lists.example.org'], [$group->getDn()]);
    Http::fake([
        'mailman.test/3.1/lists/newsletter.lists.example.org/roster/member' => Http::response(['entries' => []]),
        'mailman.test/3.1/members' => Http::response('', 201),
    ]);

    $this->get(URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
        'realm' => $uid, 'id' => $member->id, 'hash' => sha1((string) $member->email),
    ]))->assertRedirect();

    Http::assertSent(fn ($request): bool => $request->url() === 'http://mailman.test/3.1/members' && $request['subscriber'] === $member->email);
});
