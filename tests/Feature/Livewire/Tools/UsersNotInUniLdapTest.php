<?php

use App\Ldap\Domain;
use App\Ldap\User as LdapUser;
use App\Livewire\Tools\UsersNotInUniLdap;
use App\Models\ActivityLog;
use App\Models\ProfilePicture;
use App\Models\RoleMembership;
use App\Models\User as DbUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use LdapRecord\Connection;
use LdapRecord\Container;
use Livewire\Livewire;
use Tests\Support\TestLdap;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config(['ldap.connections.uni.base_dn' => 'ou=People,dc=stumv,dc=de']);

    Container::addConnection(new Connection([
        'hosts' => config('ldap.connections.default.hosts'),
        'port' => config('ldap.connections.default.port'),
        'base_dn' => 'ou=People,dc=stumv,dc=de',
    ]), 'uni');
});

/** Members' addresses are @example.test; only registered domains are compared at all. */
function registerExampleDomain(string $realmUid): void
{
    $domain = new Domain(['dc' => 'example.test']);
    $domain->setDn('dc=example.test,'.Domain::dnRoot($realmUid));
    $domain->save();
}

test('the page 404s when the uni LDAP connection has no base_dn configured', function (): void {
    config(['ldap.connections.uni.base_dn' => null]);
    $community = newCommunity();
    actingAsModerator($community);

    Livewire::test(UsersNotInUniLdap::class, ['realm' => $community])
        ->assertStatus(404);
});

test('a member missing from the university LDAP is listed without crashing', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();

    $domain = new Domain(['dc' => 'example.test']);
    $domain->setDn('dc=example.test,'.Domain::dnRoot($uid));
    $domain->save();

    $member = TestLdap::member($community);
    actingAsModerator($community);

    Livewire::test(UsersNotInUniLdap::class, ['realm' => $community])
        ->call('searchForUsersNotInUniLdap')
        ->assertSet('comparisonCompleted', true)
        ->assertSee($member->username);
});

test('checking members against the university LDAP uses a single batched query, not one per member', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();

    $domain = new Domain(['dc' => 'example.test']);
    $domain->setDn('dc=example.test,'.Domain::dnRoot($uid));
    $domain->save();

    TestLdap::member($community);
    TestLdap::member($community);
    TestLdap::member($community);
    actingAsModerator($community);

    $mailQueries = [];
    Container::getInstance()->getDispatcher()->listen('LdapRecord\Query\Events\*', function ($eventName, $events) use (&$mailQueries): void {
        foreach ($events as $event) {
            $query = $event->getQuery()->getUnescapedQuery();
            if (str_contains($query, 'mail=')) {
                $mailQueries[] = $query;
            }
        }
    });

    Livewire::test(UsersNotInUniLdap::class, ['realm' => $community])
        ->call('searchForUsersNotInUniLdap');

    expect($mailQueries)->toHaveCount(1);
});

test('checking more than 10 members batches the uni LDAP lookup in groups of 10', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();

    $domain = new Domain(['dc' => 'example.test']);
    $domain->setDn('dc=example.test,'.Domain::dnRoot($uid));
    $domain->save();

    foreach (range(1, 15) as $i) {
        TestLdap::member($community);
    }
    actingAsModerator($community);

    $mailQueries = [];
    Container::getInstance()->getDispatcher()->listen('LdapRecord\Query\Events\*', function ($eventName, $events) use (&$mailQueries): void {
        foreach ($events as $event) {
            $query = $event->getQuery()->getUnescapedQuery();
            if (str_contains($query, 'mail=')) {
                $mailQueries[] = $query;
            }
        }
    });

    Livewire::test(UsersNotInUniLdap::class, ['realm' => $community])
        ->call('searchForUsersNotInUniLdap');

    expect($mailQueries)->toHaveCount(2);
    foreach ($mailQueries as $query) {
        expect(substr_count((string) $query, 'mail='))->toBeLessThanOrEqual(10);
    }
});

test('the uni LDAP batch size is configurable via ldap.uni_batch_size', function (): void {
    config(['ldap.uni_batch_size' => 5]);

    $community = newCommunity();
    $uid = $community->getShortCode();

    $domain = new Domain(['dc' => 'example.test']);
    $domain->setDn('dc=example.test,'.Domain::dnRoot($uid));
    $domain->save();

    foreach (range(1, 12) as $i) {
        TestLdap::member($community);
    }
    actingAsModerator($community);

    $mailQueries = [];
    Container::getInstance()->getDispatcher()->listen('LdapRecord\Query\Events\*', function ($eventName, $events) use (&$mailQueries): void {
        foreach ($events as $event) {
            $query = $event->getQuery()->getUnescapedQuery();
            if (str_contains($query, 'mail=')) {
                $mailQueries[] = $query;
            }
        }
    });

    Livewire::test(UsersNotInUniLdap::class, ['realm' => $community])
        ->call('searchForUsersNotInUniLdap');

    // 12 candidates at a batch size of 5 -> 3 batches (5, 5, 2).
    expect($mailQueries)->toHaveCount(3);
    foreach ($mailQueries as $query) {
        expect(substr_count((string) $query, 'mail='))->toBeLessThanOrEqual(5);
    }
});

test('results are sorted by name', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();

    $domain = new Domain(['dc' => 'example.test']);
    $domain->setDn('dc=example.test,'.Domain::dnRoot($uid));
    $domain->save();

    $zebra = TestLdap::makeUser(community: $community);
    $zebra->fill(['cn' => 'Zebra'])->save();

    $apple = TestLdap::makeUser(community: $community);
    $apple->fill(['cn' => 'Apple'])->save();

    $mango = TestLdap::makeUser(community: $community);
    $mango->fill(['cn' => 'Mango'])->save();

    actingAsModerator($community);

    $html = Livewire::test(UsersNotInUniLdap::class, ['realm' => $community])
        ->call('searchForUsersNotInUniLdap')
        ->html();

    $posApple = strpos($html, 'Apple');
    $posMango = strpos($html, 'Mango');
    $posZebra = strpos($html, 'Zebra');

    expect($posApple)->toBeLessThan($posMango)
        ->and($posMango)->toBeLessThan($posZebra);
});

test('the search field filters results by name', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();

    $domain = new Domain(['dc' => 'example.test']);
    $domain->setDn('dc=example.test,'.Domain::dnRoot($uid));
    $domain->save();

    $apple = TestLdap::makeUser(community: $community);
    $apple->fill(['cn' => 'Apple'])->save();

    $mango = TestLdap::makeUser(community: $community);
    $mango->fill(['cn' => 'Mango'])->save();

    actingAsModerator($community);

    Livewire::test(UsersNotInUniLdap::class, ['realm' => $community])
        ->call('searchForUsersNotInUniLdap')
        ->assertSee('Apple')
        ->assertSee('Mango')
        ->set('search', 'App')
        ->assertSee('Apple')
        ->assertDontSee('Mango');
});

test('deleting a user removes the LDAP entry, database rows, and profile picture', function (): void {
    Storage::fake('public');

    $community = newCommunity();
    $member = TestLdap::member($community);
    registerExampleDomain($community->getShortCode());
    actingAsSuperAdmin();

    Storage::disk('public')->put('avatars/some-file-id.webp', 'fake-image-contents');
    ProfilePicture::create([
        'user' => $member->username,
        'realm' => $community->getShortCode(),
        'file_id' => 'some-file-id',
    ]);

    Livewire::test(UsersNotInUniLdap::class, ['realm' => $community])
        ->set('userToDelete', $member->username)
        ->call('deleteUser');

    expect(TestLdap::findByUsername($member->username))->toBeNull()
        ->and(DbUser::where('username', $member->username)->exists())->toBeFalse()
        ->and(ProfilePicture::where('user', $member->username)->exists())->toBeFalse()
        ->and(ActivityLog::sole()->only(['action', 'subject_id']))->toBe(['action' => 'member.deleted', 'subject_id' => $member->uid]);
    Storage::disk('public')->assertMissing('avatars/some-file-id.webp');
});

test('deleting a user without a profile picture does not error', function (): void {
    $community = newCommunity();
    $member = TestLdap::member($community);
    registerExampleDomain($community->getShortCode());
    actingAsSuperAdmin();

    Livewire::test(UsersNotInUniLdap::class, ['realm' => $community])
        ->set('userToDelete', $member->username)
        ->call('deleteUser')
        ->assertOk();

    expect(TestLdap::findByUsername($member->username))->toBeNull();
});

test('locking a user sets the LDAP lock attribute', function (): void {
    $community = newCommunity();
    $member = TestLdap::member($community);
    actingAsSuperAdmin();

    Livewire::test(UsersNotInUniLdap::class, ['realm' => $community])
        ->set('userToLock', $member->username)
        ->call('lockUser')
        ->assertOk();

    expect(LdapUser::isLockedByUsername($member->username, $community->peopleDn()))->toBeTrue()
        ->and(ActivityLog::sole()->only(['action', 'subject_id']))->toBe(['action' => 'member.locked', 'subject_id' => $member->uid]);
});

test('a realm admin may lock a user', function (): void {
    $community = newCommunity();
    $member = TestLdap::member($community);
    actingAsAdmin($community);

    Livewire::test(UsersNotInUniLdap::class, ['realm' => $community])
        ->set('userToLock', $member->username)
        ->call('lockUser')
        ->assertOk();

    expect(LdapUser::isLockedByUsername($member->username, $community->peopleDn()))->toBeTrue();
});

test('a realm admin may delete a user', function (): void {
    $community = newCommunity();
    $member = TestLdap::member($community);
    registerExampleDomain($community->getShortCode());
    actingAsAdmin($community);

    Livewire::test(UsersNotInUniLdap::class, ['realm' => $community])
        ->set('userToDelete', $member->username)
        ->call('deleteUser')
        ->assertOk();

    expect(TestLdap::findByUsername($member->username))->toBeNull();
});

test('an admin cannot delete a member the tool would not list', function (): void {
    $community = newCommunity();
    $member = TestLdap::member($community);
    actingAsAdmin($community);

    // no registered domain, so the member is never compared against the uni LDAP
    Livewire::test(UsersNotInUniLdap::class, ['realm' => $community])
        ->set('userToDelete', $member->username)
        ->call('deleteUser')
        ->assertNotFound();

    expect(TestLdap::findByUsername($member->username))->not->toBeNull();
});

test('a moderator may not delete a user', function (): void {
    $community = newCommunity();
    $member = TestLdap::member($community);
    actingAsModerator($community);

    Livewire::test(UsersNotInUniLdap::class, ['realm' => $community])
        ->set('userToDelete', $member->username)
        ->call('deleteUser')
        ->assertForbidden();

    expect(TestLdap::findByUsername($member->username))->not->toBeNull();
});

test('a moderator sees neither the lock nor the delete button', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();

    $domain = new Domain(['dc' => 'example.test']);
    $domain->setDn('dc=example.test,'.Domain::dnRoot($uid));
    $domain->save();

    TestLdap::member($community);
    actingAsModerator($community);

    Livewire::test(UsersNotInUniLdap::class, ['realm' => $community])
        ->call('searchForUsersNotInUniLdap')
        ->assertDontSee(__('tools.lock'))
        ->assertDontSee(__('tools.delete'));
});

test('a moderator may not lock a user', function (): void {
    $community = newCommunity();
    $member = TestLdap::member($community);
    actingAsModerator($community);

    Livewire::test(UsersNotInUniLdap::class, ['realm' => $community])
        ->set('userToLock', $member->username)
        ->call('lockUser')
        ->assertForbidden();

    expect(LdapUser::isLockedByUsername($member->username, $community->peopleDn()))->toBeFalse();
});

test('the result list marks members that are already locked', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();

    $domain = new Domain(['dc' => 'example.test']);
    $domain->setDn('dc=example.test,'.Domain::dnRoot($uid));
    $domain->save();

    $member = TestLdap::member($community);
    actingAsSuperAdmin();

    Livewire::test(UsersNotInUniLdap::class, ['realm' => $community])
        ->call('searchForUsersNotInUniLdap')
        ->assertSee(__('tools.lock'))
        ->set('userToLock', $member->username)
        ->call('lockUser')
        ->assertDontSee(__('tools.lock'))
        ->call('searchForUsersNotInUniLdap')
        ->assertDontSee(__('tools.lock'));
});

test('results flag accounts that still hold an active role', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();

    $domain = new Domain(['dc' => 'example.test']);
    $domain->setDn('dc=example.test,'.Domain::dnRoot($uid));
    $domain->save();

    $committee = TestLdap::makeCommittee($community, 'fsr');
    TestLdap::makeRole($committee, 'mitglied');
    $active = TestLdap::member($community);
    $former = TestLdap::member($community);
    RoleMembership::create(['realm' => $uid, 'role_cn' => 'mitglied', 'committee_dn' => $committee->getDn(), 'username' => $active->username, 'from' => today()->subMonth()]);
    RoleMembership::create(['realm' => $uid, 'role_cn' => 'mitglied', 'committee_dn' => $committee->getDn(), 'username' => $former->username, 'from' => today()->subYear(), 'until' => today()->subMonth()]);
    actingAsModerator($community);

    $results = collect(Livewire::test(UsersNotInUniLdap::class, ['realm' => $community])
        ->call('searchForUsersNotInUniLdap')
        ->assertSee(__('tools.has_active_role'))
        ->get('results'))->keyBy('uid');

    expect($results[$active->username]['has_active_role'])->toBeTrue()
        ->and($results[$former->username]['has_active_role'])->toBeFalse();
});

test('deleting or locking a user asks for confirmation first', function (): void {
    $community = newCommunity();
    actingAsAdmin($community);

    Livewire::test(UsersNotInUniLdap::class, ['realm' => $community])
        ->call('confirmDeleteUser', 'someone')
        ->assertSet('userToDelete', 'someone')
        ->call('confirmLockUser', 'someone')
        ->assertSet('userToLock', 'someone')
        ->assertDispatched('modal-show');
});
