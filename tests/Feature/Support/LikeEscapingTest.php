<?php

use App\Ldap\Committee;
use App\Ldap\Role;
use App\Models\GroupMembership;
use App\Models\PassportClient;
use App\Models\RoleMembership;
use App\Support\Accounts\AccountPurger;
use App\Support\Like;
use App\Support\Pdf\MembershipCertificate;
use App\Support\RealmDataPurger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TestLdap;

uses(RefreshDatabase::class);

/** Two realms whose short codes differ only where the first has an underscore. */
function lookalikeRealms(): array
{
    $suffix = bin2hex(random_bytes(3));

    return [newCommunity('tl_'.$suffix), newCommunity('tlx'.$suffix)];
}

function lookalikeMembership(Committee $committee, Role $role, string $username): RoleMembership
{
    return RoleMembership::create([
        'role_cn' => $role->getFirstAttribute('cn'),
        'committee_dn' => $committee->getDn(),
        'username' => $username,
        'from' => today()->subMonth(),
    ]);
}

test('memberships of a lookalike realm are not listed', function (): void {
    [$realm, $lookalike] = lookalikeRealms();
    $committee = TestLdap::makeCommittee($lookalike, 'fsr');
    lookalikeMembership($committee, TestLdap::makeRole($committee, 'mitglied'), 'jdoe');

    expect(MembershipCertificate::memberships($realm->getShortCode(), 'jdoe', false))->toBe([]);
});

test('purging an account keeps memberships of a lookalike realm', function (): void {
    [$realm, $lookalike] = lookalikeRealms();
    $committee = TestLdap::makeCommittee($lookalike, 'fsr');
    $membership = lookalikeMembership($committee, TestLdap::makeRole($committee, 'mitglied'), 'jdoe');

    AccountPurger::purge($realm, 'jdoe');

    expect($membership->fresh())->not->toBeNull();
});

test('purging a realm keeps group mappings of a lookalike realm', function (): void {
    [$realm, $lookalike] = lookalikeRealms();
    $committee = TestLdap::makeCommittee($lookalike, 'fsr');
    $mapping = GroupMembership::create([
        'group_dn' => TestLdap::makeGroup($lookalike, 'lecturers')->getDn(),
        'role_dn' => TestLdap::makeRole($committee, 'mitglied')->getDn(),
    ]);

    RealmDataPurger::purge($realm->getShortCode());

    expect($mapping->fresh())->not->toBeNull();
});

test('search terms match underscores and percent signs literally', function (): void {
    $community = newCommunity();
    foreach (['App_1', 'AppX1', '100% App', '1000 App'] as $name) {
        PassportClient::forceCreate(['name' => $name, 'secret' => null, 'provider' => null, 'redirect_uris' => [], 'grant_types' => [], 'revoked' => false, 'community_uid' => $community->getShortCode()]);
    }

    expect(PassportClient::whereLike('name', Like::contains('p_1'))->pluck('name')->all())->toBe(['App_1'])
        ->and(PassportClient::whereLike('name', Like::contains('0%'))->pluck('name')->all())->toBe(['100% App']);
});
