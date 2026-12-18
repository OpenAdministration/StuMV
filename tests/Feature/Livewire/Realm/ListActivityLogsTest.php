<?php

use App\Ldap\Community;
use App\Ldap\User as LdapUser;
use App\Livewire\Realm\ListActivityLogs;
use App\Models\ActivityLog;
use App\Models\RoleMembership;
use App\Support\ActivityLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\TestLdap;

uses(RefreshDatabase::class);

function logEntry(?string $realm, string $action, array $attributes = []): ActivityLog
{
    return ActivityLog::forceCreate(['realm' => $realm, 'action' => $action, ...$attributes]);
}

test('a realm admin sees their realm\'s entries with actor, action and changed fields', function (): void {
    $community = newCommunity();
    $admin = actingAsAdmin($community);
    logEntry($community->getShortCode(), 'role.updated', [
        'actor_type' => 'user',
        'actor_id' => $admin->uid,
        'subject_label' => 'Kassenwart',
        'details' => ['description' => ['old' => 'Kasse', 'new' => 'Kassenwart']],
    ]);
    logEntry(newCommunity()->getShortCode(), 'role.deleted', ['subject_label' => 'Fremde Rolle']);

    $this->get(route('realms.activity-log', ['realm' => $community->getShortCode()]))
        ->assertOk()
        ->assertSee(__('activity_log.actions.role.updated'))
        // a missing translation would show its key instead
        ->assertDontSee('activity_log.actions.')
        ->assertSee($admin->full_name)
        ->assertSee(__('activity_log.fields.description').':')
        ->assertSee('Kasse → Kassenwart')
        ->assertDontSee('Fremde Rolle');
});

test('entries can be filtered by action, affected object and date', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    actingAsAdmin($community);
    logEntry($uid, 'role.created', ['subject_label' => 'Kasse', 'created_at' => '2026-01-10 12:00:00']);
    logEntry($uid, 'group.created', ['subject_label' => 'Newsletter', 'created_at' => '2026-03-10 12:00:00']);

    Livewire::test(ListActivityLogs::class, ['realm' => $community])
        ->set('actions', ['group.created'])
        ->assertSee('Newsletter')->assertDontSee('Kasse')
        ->set('actions', ['group.created', 'role.created'])
        ->assertSee('Newsletter')->assertSee('Kasse')
        ->set('actions', [])
        ->set('search', 'kas')
        ->assertSee('Kasse')->assertDontSee('Newsletter')
        ->set('search', '')
        ->set('from', '2026-02-01T00:00')
        ->assertSee('Newsletter')->assertDontSee('Kasse');
});

test('the system and deleted accounts are shown as such', function (): void {
    $community = newCommunity();
    actingAsAdmin($community);
    logEntry($community->getShortCode(), 'member.deleted', ['subject_label' => 'A']);
    logEntry($community->getShortCode(), 'role.created', ['subject_label' => 'B', 'actor_type' => 'user', 'actor_id' => 'gone-uuid']);

    Livewire::test(ListActivityLogs::class, ['realm' => $community])
        ->assertSee(__('activity_log.system'))
        ->assertSee(__('activity_log.deleted_actor'));
});

test('neither members nor moderators nor admins of another realm can open it', function (): void {
    $community = newCommunity();
    $route = route('realms.activity-log', ['realm' => $community->getShortCode()]);

    actingAsMember($community);
    $this->get($route)->assertForbidden();
    actingAsModerator($community);
    $this->get($route)->assertForbidden();
    actingAsAdmin(newCommunity());
    $this->get($route)->assertForbidden();
});

test('in the admin realm a superadmin sees the entries of every realm and those of none', function (): void {
    $community = newCommunity();
    logEntry($community->getShortCode(), 'role.created', ['subject_label' => 'Kasse']);
    logEntry(null, 'mailman_domain.updated', ['subject_label' => 'lists.example.org']);
    actingAsSuperAdmin();

    $this->get(route('realms.activity-log', ['realm' => Community::ADMIN_REALM_UID]))
        ->assertOk()
        ->assertSee('Kasse')
        ->assertSee($community->getShortCode())
        ->assertSee('lists.example.org');
});

test('the sidebar links to the activity log for admins only', function (): void {
    $community = newCommunity();
    $link = route('realms.activity-log', ['realm' => $community->getShortCode()]);

    actingAsModerator($community);
    $this->get(route('realms.dashboard', ['realm' => $community->getShortCode()]))->assertOk()->assertDontSee($link);
    actingAsAdmin($community);
    $this->get(route('realms.dashboard', ['realm' => $community->getShortCode()]))->assertOk()->assertSee($link);
});

test('a person referred to by entryUUID is shown by name while the account exists', function (): void {
    $community = newCommunity();
    $member = TestLdap::member($community);
    actingAsAdmin($community);
    logEntry($community->getShortCode(), 'role_membership.created', ['subject_label' => 'mitglied (fsr)', 'details' => ['person' => $member->uid]]);
    logEntry($community->getShortCode(), 'role_membership.deleted', ['subject_label' => 'leitung (fsr)', 'details' => ['person' => 'gone-uuid']]);

    Livewire::test(ListActivityLogs::class, ['realm' => $community])
        ->assertSee(__('activity_log.fields.person').':')
        ->assertSee($member->full_name)
        ->assertSee('gone-uuid');
});

test('people link to their profile, as actor, subject and in the details', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $member = TestLdap::member($community);
    $admin = actingAsAdmin($community);
    logEntry($uid, 'member.locked', ['actor_type' => 'user', 'actor_id' => $admin->uid, 'subject_type' => LdapUser::class, 'subject_id' => $member->uid, 'subject_label' => 'Gesperrte Person']);
    logEntry($uid, 'role_membership.created', ['subject_label' => 'mitglied (fsr)', 'details' => ['person' => $member->uid]]);

    $html = Livewire::test(ListActivityLogs::class, ['realm' => $community])->html();

    expect($html)->toContain('href="'.route('profile', ['realm' => $uid, 'username' => $admin->username]).'"')
        ->and(substr_count($html, 'href="'.route('profile', ['realm' => $uid, 'username' => $member->username]).'"'))->toBe(2);
});

test('the time filter reads times in the browser\'s timezone and includes the whole last minute', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    actingAsAdmin($community);
    logEntry($uid, 'role.created', ['subject_label' => 'Kasse', 'created_at' => '2026-01-10 11:59:30']);
    logEntry($uid, 'group.created', ['subject_label' => 'Newsletter', 'created_at' => '2026-01-10 12:01:00']);

    // 13:00 in Berlin is 12:00 UTC in January
    Livewire::test(ListActivityLogs::class, ['realm' => $community])
        ->set('timezone', 'Europe/Berlin')
        ->set('until', '2026-01-10T12:59')
        ->assertSee('Kasse')->assertDontSee('Newsletter')
        ->set('until', '')
        ->set('from', '2026-01-10T13:00')
        ->assertSee('Newsletter')->assertDontSee('Kasse');
});

test('committees, roles and groups link to their page while they exist', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    $role = TestLdap::makeRole($committee, 'kasse');
    actingAsAdmin($community);
    $log = resolve(ActivityLogger::class);
    $log->recordEntry('committee.updated', $uid, $committee);
    $log->recordEntry('role.updated', $uid, $role);
    $log->recordEntry('group.created', $uid, TestLdap::makeGroup($community, 'alle'));
    $gone = TestLdap::makeCommittee($community, 'weg');
    $log->recordEntry('committee.deleted', $uid, $gone);
    $gone->delete();

    $html = Livewire::test(ListActivityLogs::class, ['realm' => $community])->html();

    expect($html)->toContain('href="'.route('committees.roles', ['realm' => $uid, 'ou' => 'fsr']).'"')
        ->and($html)->toContain('href="'.route('committees.roles.members', ['realm' => $uid, 'ou' => 'fsr', 'cn' => 'kasse']).'"')
        ->and($html)->toContain('href="'.route('realms.groups.roles', ['realm' => $uid, 'cn' => 'alle']).'"')
        ->and($html)->not->toContain(route('committees.roles', ['realm' => $uid, 'ou' => 'weg']));
});

test('role memberships link to their role', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    TestLdap::makeRole($committee, 'kasse');
    $member = TestLdap::member($community);
    actingAsAdmin($community);
    $membership = RoleMembership::forceCreate([
        'realm' => $uid, 'username' => $member->username, 'committee_dn' => $committee->getDn(), 'role_cn' => 'kasse', 'from' => now(),
    ]);
    logEntry($uid, 'role_membership.created', ['subject_type' => RoleMembership::class, 'subject_id' => $membership->id, 'subject_label' => 'kasse (fsr)']);

    expect(Livewire::test(ListActivityLogs::class, ['realm' => $community])->html())
        ->toContain('href="'.route('committees.roles.members', ['realm' => $uid, 'ou' => 'fsr', 'cn' => 'kasse']).'"');
});
