<?php

use App\Livewire\Realm\ListMembers;
use App\Models\ActivityLog;
use App\Models\User;
use App\Support\Auth\LdapPassword;
use App\Support\Auth\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LdapRecord\Container;
use Livewire\Livewire;
use Tests\Support\TestLdap;

uses(RefreshDatabase::class);

/**
 * admin/moderator (and the profile link they gate) are the same check for
 * every row - they only depend on $community, never on the row's member -
 * so they must be computed once per page, not once per row and per menu item
 * (which would multiply an LDAP-hitting community admins/moderators group
 * lookup by several checks per row).
 */
function countAdminAndModeratorGroupQueries(Closure $callback): int
{
    $queries = 0;
    Container::getInstance()->getDispatcher()->listen('LdapRecord\Query\Events\*', function ($eventName, $events) use (&$queries): void {
        foreach ($events as $event) {
            $query = $event->getQuery()->getUnescapedQuery();
            if (str_contains($query, 'cn=admins') || str_contains($query, 'cn=moderators')) {
                $queries++;
            }
        }
    });

    $callback();

    return $queries;
}

/**
 * Create a community member with the given display name - set on both the
 * LDAP entry (the list's source of truth is the LDAP members group, so this
 * is what actually shows up) and the database row (still used for the
 * PDF export and other DB-backed lookups).
 */
function realmMember(string $realmUid, string $fullName): string
{
    $member = TestLdap::member($realmUid);
    User::where('username', $member->username)->update([
        'realm' => $realmUid,
        'full_name' => $fullName,
    ]);
    TestLdap::findByUsername($member->username)->fill(['cn' => $fullName])->save();

    return $member->username;
}

test('members are listed sorted by name', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    realmMember($uid, 'Zebra Person');
    realmMember($uid, 'Apple Person');
    realmMember($uid, 'Mango Person');
    actingAsMember($community);

    $html = Livewire::test(ListMembers::class, ['realm' => $community])
        ->call('loadMembers')
        ->html();

    $posApple = strpos($html, 'Apple Person');
    $posMango = strpos($html, 'Mango Person');
    $posZebra = strpos($html, 'Zebra Person');

    expect($posApple)->toBeLessThan($posMango)
        ->and($posMango)->toBeLessThan($posZebra);
});

test('sortBy toggles direction and re-sorts the member list descending', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    realmMember($uid, 'Zebra Person');
    realmMember($uid, 'Apple Person');
    realmMember($uid, 'Mango Person');
    actingAsMember($community);

    $html = Livewire::test(ListMembers::class, ['realm' => $community])
        ->call('loadMembers')
        ->call('sortBy', 'cn')
        ->assertSet('sortDirection', 'desc')
        ->html();

    $posApple = strpos($html, 'Apple Person');
    $posMango = strpos($html, 'Mango Person');
    $posZebra = strpos($html, 'Zebra Person');

    expect($posZebra)->toBeLessThan($posMango)
        ->and($posMango)->toBeLessThan($posApple);
});

test('the member list filters by name', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    realmMember($uid, 'Alice Wonder');
    realmMember($uid, 'Bob Builder');
    actingAsMember($community);

    Livewire::test(ListMembers::class, ['realm' => $community])
        ->call('loadMembers')
        ->set('search', 'Alice')
        ->assertSee('Alice Wonder')
        ->assertDontSee('Bob Builder');
});

test('the browser tab title includes the community name', function (): void {
    app()->setLocale('en');
    $community = newCommunity();
    actingAsMember($community);

    $this->get(route('realms.members', ['realm' => $community->getShortCode()]))
        ->assertOk()
        ->assertSee('<title>Members of '.$community->getLongName().' | ', false);
});

test('search stays scoped to the community and does not leak other realms', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    actingAsMember($community);

    // A member of THIS realm whose name does not match the search term.
    realmMember($uid, 'Alice Mine');

    // A member of a DIFFERENT realm's own People branch whose username
    // contains the search term - the list is scoped by physical location
    // now, so this checks that scoping, not just an unrelated/unplaced user.
    $otherCommunity = newCommunity();
    $leakUid = 'zzleak'.bin2hex(random_bytes(3));
    $leakLdapUser = TestLdap::makeUser($leakUid, $otherCommunity);
    $leakLdapUser->fill(['cn' => 'Leaker Person'])->save();
    User::factory()->create([
        'username' => $leakUid,
        'realm' => $otherCommunity->getShortCode(),
        'full_name' => 'Leaker Person',
    ]);

    Livewire::test(ListMembers::class, ['realm' => $community])
        ->call('loadMembers')
        ->set('search', 'zzleak')
        ->assertDontSee('Leaker Person');
});

test('an admin sees a working profile link for members', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $username = realmMember($uid, 'Alice Wonder');
    actingAsAdmin($community);

    Livewire::test(ListMembers::class, ['realm' => $community])
        ->call('loadMembers')
        ->assertSeeHtml('href="'.route('profile', ['realm' => $uid, 'username' => $username]).'"');
});

test('a moderator sees the export-as-PDF control for members', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $username = realmMember($uid, 'Alice Wonder');
    actingAsModerator($community);

    Livewire::test(ListMembers::class, ['realm' => $community])
        ->call('loadMembers')
        ->assertSeeHtml('href="'.route('profile.memberships.export', ['realm' => $uid, 'username' => $username]).'"');
});

test('a superadmin sees a working remove-member control', function (): void {
    // The blade previously called deletePrepare/deleteCommit, which don't
    // exist on the component (only removePrepare/removeCommit do) - clicking
    // "Remove Member" would have thrown a MethodNotFoundException.
    $community = newCommunity();
    $uid = $community->getShortCode();
    $username = realmMember($uid, 'Alice Wonder');
    actingAsSuperAdmin();

    $html = Livewire::test(ListMembers::class, ['realm' => $community])
        ->call('loadMembers')
        ->html();

    expect($html)->toContain('wire:click="removePrepare(\''.$username.'\')"')
        ->toContain('wire:submit="removeCommit"')
        ->not->toContain('deletePrepare')
        ->not->toContain('deleteCommit');
});

test('a super admin can remove a member through the full prepare/confirm flow', function (): void {
    // remove_member is superadmin-only (CommunityPolicy::remove_member) -
    // an admin can see the disabled control but not actually invoke it.
    $community = newCommunity();
    $uid = $community->getShortCode();
    $username = realmMember($uid, 'Alice Wonder');
    actingAsSuperAdmin();

    Livewire::test(ListMembers::class, ['realm' => $community])
        ->call('loadMembers')
        ->call('removePrepare', $username)
        ->assertSet('deleteMemberUsername', $username)
        ->call('removeCommit');

    expect(App\Ldap\User::query()->in($community->peopleDn())->where('uid', '=', $username)->first())->toBeNull()
        ->and(ActivityLog::sole()->only(['action', 'subject_label']))->toBe(['action' => 'member.deleted', 'subject_label' => 'Alice Wonder']);
});

test('the admin/moderator permission check does not scale with the number of members shown', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    actingAsAdmin($community);

    foreach (range(1, 2) as $i) {
        realmMember($uid, "Member $i");
    }

    $queriesForTwo = countAdminAndModeratorGroupQueries(function () use ($community): void {
        Livewire::test(ListMembers::class, ['realm' => $community])->call('loadMembers');
    });

    foreach (range(3, 8) as $i) {
        realmMember($uid, "Member $i");
    }

    $queriesForEight = countAdminAndModeratorGroupQueries(function () use ($community): void {
        Livewire::test(ListMembers::class, ['realm' => $community])->call('loadMembers');
    });

    expect($queriesForEight)->toBe($queriesForTwo);
});

test('a realm admin does not see the remove-member control', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $username = realmMember($uid, 'Alice Wonder');
    actingAsAdmin($community);

    Livewire::test(ListMembers::class, ['realm' => $community])
        ->call('loadMembers')
        ->assertDontSeeHtml('removePrepare(\''.$username.'\')');
});

test('a realm admin sees when members last logged in', function (): void {
    $community = newCommunity();
    realmMember($community->getShortCode(), 'Alice Wonder');
    actingAsAdmin($community);

    Livewire::test(ListMembers::class, ['realm' => $community])
        ->set('layout', 'table')
        ->call('loadMembers')
        ->assertSee(__('realms.last_login'))
        ->assertSee(__('realms.never_logged_in'));
});

test('a moderator does not see when members last logged in', function (): void {
    $community = newCommunity();
    realmMember($community->getShortCode(), 'Alice Wonder');
    actingAsModerator($community);

    Livewire::test(ListMembers::class, ['realm' => $community])
        ->call('loadMembers')
        ->assertDontSee(__('realms.last_login'));
});

test('a realm admin can sort members by username', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $first = realmMember($uid, 'Alice Wonder');
    $second = realmMember($uid, 'Bob Builder');
    // natural order like the list itself - the random usernames contain digits
    [$low, $high] = strnatcasecmp($first, $second) < 0 ? [$first, $second] : [$second, $first];
    actingAsAdmin($community);

    $html = Livewire::test(ListMembers::class, ['realm' => $community])
        ->call('loadMembers')
        ->call('sortBy', 'uid')
        ->call('sortBy', 'uid')
        ->html();

    expect(strpos($html, (string) $high))->toBeLessThan(strpos($html, (string) $low));
});

test('usernames are sorted naturally, so a 9 comes before a 12', function (): void {
    $community = newCommunity();
    $suffix = bin2hex(random_bytes(3));
    foreach (["member12{$suffix}", "member9{$suffix}"] as $username) {
        TestLdap::databaseUser(TestLdap::makeUser($username, $community), $community);
    }
    actingAsAdmin($community);

    $html = Livewire::test(ListMembers::class, ['realm' => $community])
        ->call('loadMembers')
        ->call('sortBy', 'uid')
        ->html();

    expect(strpos($html, "member9{$suffix}"))->toBeLessThan(strpos($html, "member12{$suffix}"));
});

test('a realm admin can sort members by last login', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    realmMember($uid, 'Never Loggedin');
    $active = realmMember($uid, 'Recently Active');

    // a real bind is what makes slapd record pwdLastSuccess
    $ldapUser = TestLdap::findByUsername($active);
    $ldapUser->fill(['userPassword' => LdapPassword::hash('Test-password1')])->save();
    expect($ldapUser->getConnection()->auth()->attempt($ldapUser->getDn(), 'Test-password1'))->toBeTrue();

    actingAsAdmin($community);

    $component = Livewire::test(ListMembers::class, ['realm' => $community])
        ->call('loadMembers')
        ->call('sortBy', 'last_login');

    $html = $component->html();
    expect(strpos($html, 'Never Loggedin'))->toBeLessThan(strpos($html, 'Recently Active'));

    $html = $component->call('sortBy', 'last_login')->html();
    expect(strpos($html, 'Recently Active'))->toBeLessThan(strpos($html, 'Never Loggedin'));
});

test('a login without an LDAP bind, e.g. via an identity provider, counts as last login', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    realmMember($uid, 'Never Loggedin');
    $viaProvider = realmMember($uid, 'Via Provider');
    User::where('username', $viaProvider)->update(['last_login_at' => now()->subDay()]);
    actingAsAdmin($community);

    $html = Livewire::test(ListMembers::class, ['realm' => $community])
        ->set('layout', 'table')
        ->call('loadMembers')
        ->set('sortField', 'last_login')
        ->set('sortDirection', 'desc')
        ->html();

    expect(strpos($html, 'Via Provider'))->toBeLessThan(strpos($html, 'Never Loggedin'))
        ->and(substr_count($html, __('realms.never_logged_in')))->toBe(2);
});

test('admin-only sort orders fall back to the name for everyone else', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    realmMember($uid, 'Zebra Person');
    realmMember($uid, 'Apple Person');
    actingAsModerator($community);

    $html = Livewire::test(ListMembers::class, ['realm' => $community])
        ->set('sortField', 'last_login')
        ->call('loadMembers')
        ->html();

    expect(strpos($html, 'Apple Person'))->toBeLessThan(strpos($html, 'Zebra Person'))
        ->and($html)->not->toContain(__('realms.username'));
});

test('a realm admin can filter members by two-factor authentication', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $withTotp = realmMember($uid, 'With Totp');
    realmMember($uid, 'Without Totp');
    TestLdap::findByUsername($withTotp)->enableTotp(Totp::generateSecret());
    actingAsAdmin($community);

    Livewire::test(ListMembers::class, ['realm' => $community])
        ->call('loadMembers')
        ->set('twoFactor', 'enabled')
        ->assertSee('With Totp')
        ->assertDontSee('Without Totp')
        ->set('twoFactor', 'disabled')
        ->assertSee('Without Totp')
        ->assertDontSee('With Totp');
});

test('the two-factor filter is ignored for moderators', function (): void {
    $community = newCommunity();
    realmMember($community->getShortCode(), 'Alice Wonder');
    actingAsModerator($community);

    Livewire::test(ListMembers::class, ['realm' => $community])
        ->set('twoFactor', 'enabled')
        ->call('loadMembers')
        ->assertSee('Alice Wonder')
        ->assertDontSeeHtml('wire:model.live="twoFactor"');
});

test('a realm admin sees whether members are active and can filter by it', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    realmMember($uid, 'Active Person');
    $locked = TestLdap::findByUsername(realmMember($uid, 'Locked Person'));
    $locked->setAttribute('pwdAccountLockedTime', '00000101000000Z');
    $locked->save();
    actingAsAdmin($community);

    Livewire::test(ListMembers::class, ['realm' => $community])
        ->set('layout', 'table')
        ->call('loadMembers')
        ->assertSee(__('realms.active_column'))
        ->assertSee(__('realms.status_inactive'))
        ->set('active', 'active')
        ->assertSee('Active Person')
        ->assertDontSee('Locked Person')
        ->set('active', 'inactive')
        ->assertSee('Locked Person')
        ->assertDontSee('Active Person');
});

test('the active filter and column are hidden from moderators', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $locked = TestLdap::findByUsername(realmMember($uid, 'Locked Person'));
    $locked->setAttribute('pwdAccountLockedTime', '00000101000000Z');
    $locked->save();
    actingAsModerator($community);

    Livewire::test(ListMembers::class, ['realm' => $community])
        ->set('layout', 'table')
        ->set('active', 'active')
        ->call('loadMembers')
        ->assertSee('Locked Person')
        ->assertDontSee(__('realms.status_inactive'))
        ->assertDontSeeHtml('wire:model.live="active"');
});

test('the search ignores case and finds usernames too', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    realmMember($uid, 'Jörg Wonder');
    $bob = realmMember($uid, 'Bob Builder');
    actingAsMember($community);

    Livewire::test(ListMembers::class, ['realm' => $community])
        ->call('loadMembers')
        ->set('search', 'jÖRG')
        ->assertSee('Jörg Wonder')
        ->assertDontSee('Bob Builder')
        ->set('search', $bob)
        ->assertSee('Bob Builder')
        ->assertDontSee('Jörg Wonder');
});

test('filter characters in the search are taken literally', function (string $search): void {
    $community = newCommunity();
    realmMember($community->getShortCode(), 'Alice Wonder');
    actingAsMember($community);

    Livewire::test(ListMembers::class, ['realm' => $community])
        ->call('loadMembers')
        ->set('search', $search)
        ->assertOk()
        ->assertDontSee('Alice Wonder');
})->with(['*', ')(cn=*', '\\']);

test('members of the shown page get their photo', function (): void {
    $community = newCommunity();
    $username = realmMember($community->getShortCode(), 'Alice Wonder');
    TestLdap::findByUsername($username)->fill(['jpegPhoto' => base64_encode('photo-bytes')])->save();
    actingAsMember($community);

    Livewire::test(ListMembers::class, ['realm' => $community])
        ->call('loadMembers')
        ->assertSeeHtml('data:image/jpeg;base64,'.base64_encode('photo-bytes'));
});
