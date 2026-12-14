<?php

use App\Ldap\User;
use App\Models\IdentityProviderGroupGrant;
use App\Support\Sync\IdentityProviderGroupSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TestLdap;

uses(RefreshDatabase::class);

test('a mapped external group grants the corresponding LDAP group membership', function (): void {
    $community = newCommunity();
    $user = TestLdap::member($community);
    $group = TestLdap::makeGroup($community);
    $provider = makeIdentityProvider($community->getShortCode());
    $provider->groupMappings()->create([
        'external_group' => 'stura-member',
        'group_dn' => $group->getDn(),
    ]);

    resolve(IdentityProviderGroupSync::class)->apply($provider, $user->username, ['groups' => ['stura-member']]);

    $group->refresh();
    expect($group->members()->get()->map(fn ($u) => $u->getDn())->all())->toContain($user->ldap()->getDn());
});

test('an unmapped external group is ignored', function (): void {
    $community = newCommunity();
    $user = TestLdap::member($community);
    $group = TestLdap::makeGroup($community);
    $provider = makeIdentityProvider($community->getShortCode());
    $provider->groupMappings()->create([
        'external_group' => 'stura-member',
        'group_dn' => $group->getDn(),
    ]);

    resolve(IdentityProviderGroupSync::class)->apply($provider, $user->username, ['groups' => ['some-other-group']]);

    $group->refresh();
    expect($group->members()->get())->toBeEmpty();
});

test('applying the same groups twice does not attach the same member twice', function (): void {
    $community = newCommunity();
    $user = TestLdap::member($community);
    $group = TestLdap::makeGroup($community);
    $provider = makeIdentityProvider($community->getShortCode());
    $provider->groupMappings()->create([
        'external_group' => 'stura-member',
        'group_dn' => $group->getDn(),
    ]);

    $sync = resolve(IdentityProviderGroupSync::class);
    $sync->apply($provider, $user->username, ['groups' => ['stura-member']]);
    $sync->apply($provider, $user->username, ['groups' => ['stura-member']]);

    $group->refresh();
    expect($group->members()->get())->toHaveCount(1);
});

test('a missing groups claim is a no-op', function (): void {
    $community = newCommunity();
    $user = TestLdap::member($community);
    $group = TestLdap::makeGroup($community);
    $provider = makeIdentityProvider($community->getShortCode());
    $provider->groupMappings()->create([
        'external_group' => 'stura-member',
        'group_dn' => $group->getDn(),
    ]);

    resolve(IdentityProviderGroupSync::class)->apply($provider, $user->username, []);

    $group->refresh();
    expect($group->members()->get())->toBeEmpty();
});

test('a custom groups_claim name is honoured', function (): void {
    $community = newCommunity();
    $user = TestLdap::member($community);
    $group = TestLdap::makeGroup($community);
    $provider = makeIdentityProvider($community->getShortCode());
    $provider->update(['groups_claim' => 'memberOf']);
    $provider->groupMappings()->create([
        'external_group' => 'stura-member',
        'group_dn' => $group->getDn(),
    ]);

    resolve(IdentityProviderGroupSync::class)->apply($provider, $user->username, ['memberOf' => ['stura-member']]);

    $group->refresh();
    expect($group->members()->get())->toHaveCount(1);
});

test('a membership this sync granted is detached once its external group is no longer claimed', function (): void {
    $community = newCommunity();
    $user = TestLdap::member($community);
    $group = TestLdap::makeGroup($community);
    $provider = makeIdentityProvider($community->getShortCode());
    $provider->groupMappings()->create([
        'external_group' => 'stura-member',
        'group_dn' => $group->getDn(),
    ]);

    $sync = resolve(IdentityProviderGroupSync::class);
    $sync->apply($provider, $user->username, ['groups' => ['stura-member']]);
    $sync->apply($provider, $user->username, ['groups' => ['some-other-group']]);

    $group->refresh();
    expect($group->members()->get())->toBeEmpty();
    expect(IdentityProviderGroupGrant::where('provider_id', $provider->id)->where('username', $user->username)->count())->toBe(0);
});

test('re-granting after a detach re-attaches the membership', function (): void {
    $community = newCommunity();
    $user = TestLdap::member($community);
    $group = TestLdap::makeGroup($community);
    $provider = makeIdentityProvider($community->getShortCode());
    $provider->groupMappings()->create([
        'external_group' => 'stura-member',
        'group_dn' => $group->getDn(),
    ]);

    $sync = resolve(IdentityProviderGroupSync::class);
    $sync->apply($provider, $user->username, ['groups' => ['stura-member']]);
    $sync->apply($provider, $user->username, ['groups' => []]);
    $sync->apply($provider, $user->username, ['groups' => ['stura-member']]);

    $group->refresh();
    expect($group->members()->get()->map(fn ($u) => $u->getDn())->all())->toContain($user->ldap()->getDn());
});

test('a membership that pre-dates this sync is never detached, even after its external group later stops being claimed', function (): void {
    $community = newCommunity();
    $user = TestLdap::member($community);
    $group = TestLdap::makeGroup($community);
    $provider = makeIdentityProvider($community->getShortCode());
    $provider->groupMappings()->create([
        'external_group' => 'stura-member',
        'group_dn' => $group->getDn(),
    ]);

    // Membership already exists before this sync ever runs - e.g. granted
    // manually, or via the independent role-derived ldap:sync-groups path.
    $group->members()->attach($user->ldap());

    $sync = resolve(IdentityProviderGroupSync::class);
    $sync->apply($provider, $user->username, ['groups' => ['stura-member']]);

    // No grant row should have been recorded for a membership we didn't
    // ourselves establish.
    expect(IdentityProviderGroupGrant::where('provider_id', $provider->id)->where('username', $user->username)->count())->toBe(0);

    $sync->apply($provider, $user->username, ['groups' => []]);

    $group->refresh();
    expect($group->members()->get()->map(fn ($u) => $u->getDn())->all())->toContain($user->ldap()->getDn());
});

test('a membership granted by a different provider is not detached by this provider\'s sync', function (): void {
    $community = newCommunity();
    $user = TestLdap::member($community);
    $group = TestLdap::makeGroup($community);
    $providerA = makeIdentityProvider($community->getShortCode(), 'Provider A');
    $providerB = makeIdentityProvider($community->getShortCode(), 'Provider B');
    $providerA->groupMappings()->create([
        'external_group' => 'stura-member',
        'group_dn' => $group->getDn(),
    ]);

    $sync = resolve(IdentityProviderGroupSync::class);
    $sync->apply($providerA, $user->username, ['groups' => ['stura-member']]);
    $sync->apply($providerB, $user->username, ['groups' => []]);

    $group->refresh();
    expect($group->members()->get()->map(fn ($u) => $u->getDn())->all())->toContain($user->ldap()->getDn());
});

test('a person missing from LDAP is skipped', function (): void {
    $community = newCommunity();
    $group = TestLdap::makeGroup($community);
    $provider = makeIdentityProvider($community->getShortCode());
    $provider->groupMappings()->create(['external_group' => 'stura-member', 'group_dn' => $group->getDn()]);

    resolve(IdentityProviderGroupSync::class)->apply($provider, 'nobody-here', ['groups' => ['stura-member']]);

    expect(IdentityProviderGroupGrant::count())->toBe(0);
});

test('a stored mapping to a group outside the realm\'s groups grants nothing', function (callable $target): void {
    $community = newCommunity();
    $user = TestLdap::member($community);
    $group = $target($community);
    $provider = makeIdentityProvider($community->getShortCode());
    $provider->groupMappings()->create([
        'external_group' => 'stura-member',
        'group_dn' => $group->getDn(),
    ]);

    resolve(IdentityProviderGroupSync::class)->apply($provider, $user->username, ['groups' => ['stura-member']]);

    expect($group->fresh()->getAttribute('uniqueMember'))->not->toContain($user->ldap()->getDn())
        ->and(IdentityProviderGroupGrant::exists())->toBeFalse();
})->with([
    'the realm admins' => [fn ($community) => $community->adminsGroup()],
    'another realm\'s group' => [fn () => TestLdap::makeGroup(newCommunity())],
]);

test('the group goes to the account in the provider\'s realm, not a namesake elsewhere', function (): void {
    $community = newCommunity();
    $username = 'dup'.bin2hex(random_bytes(4));
    // the namesake comes first, so a search across all realms would find it
    $accounts = [];
    foreach ([newCommunity(), $community] as $realm) {
        $account = new User(['uid' => $username, 'cn' => 'Namesake', 'sn' => 'Namesake']);
        $account->setDn("uid=$username,".$realm->peopleDn());
        $account->save();
        $accounts[] = $account;
    }

    [$namesake, $account] = $accounts;
    $group = TestLdap::makeGroup($community);
    $provider = makeIdentityProvider($community->getShortCode());
    $provider->groupMappings()->create(['external_group' => 'stura-member', 'group_dn' => $group->getDn()]);

    resolve(IdentityProviderGroupSync::class)->apply($provider, $username, ['groups' => ['stura-member']]);

    expect($group->fresh()->getAttribute('uniqueMember'))->toContain($account->getDn())
        ->not->toContain($namesake->getDn());
});
