<?php

use App\Ldap\Role;
use App\Livewire\Committee\AddUserToRole;
use App\Livewire\Committee\EditRoleMembership;
use App\Livewire\Committee\ListRoleMembers;
use App\Livewire\Committee\TerminateRoleMemberships;
use App\Models\RoleMembership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\TestLdap;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->community = newCommunity();
    $this->committee = TestLdap::makeCommittee($this->community, 'fsr');
    $this->role = TestLdap::makeRole($this->committee, 'mitglied');
    $this->member = TestLdap::member($this->community);
    $this->params = ['realm' => $this->community, 'ou' => 'fsr', 'cn' => 'mitglied'];
    actingAsModerator($this->community);
});

function membershipToSync(): RoleMembership
{
    return RoleMembership::create([
        'realm' => test()->community->getShortCode(),
        'role_cn' => 'mitglied',
        'committee_dn' => test()->committee->getDn(),
        'username' => test()->member->username,
        'from' => today()->subMonth(),
    ]);
}

$warned = fn (string $name, array $params): bool => $params['dataset']['variant'] === 'warning'
    && $params['slots']['text'] === __('roles.ldap_sync_failed');

test('adding a member warns when LDAP could not be updated', function () use ($warned): void {
    failLdapWrites(Role::class);

    Livewire::test(AddUserToRole::class, $this->params)
        ->set('usernames', [$this->member->username])
        ->set('start_date', today()->format('Y-m-d'))
        ->call('save')
        ->assertDispatched('toast-show', $warned);

    expect(RoleMembership::where('username', $this->member->username)->exists())->toBeTrue();
});

test('editing a membership warns when LDAP could not be updated', function () use ($warned): void {
    $membership = membershipToSync();
    failLdapWrites(Role::class);

    Livewire::test(EditRoleMembership::class, [...$this->params, 'id' => $membership->id])
        ->set('comment', 'changed')
        ->call('save')
        ->assertDispatched('toast-show', $warned);
});

test('removing a member warns when LDAP could not be updated', function () use ($warned): void {
    $membership = membershipToSync();
    TestLdap::attach($this->role, $this->member->ldap());
    failLdapWrites(Role::class);

    Livewire::test(ListRoleMembers::class, $this->params)
        ->call('prepareDeletion', $membership->id)
        ->call('commitDeletion')
        ->assertDispatched('toast-show', $warned);
});

test('ending memberships warns when LDAP could not be updated', function () use ($warned): void {
    $membership = membershipToSync();
    failLdapWrites(Role::class);

    Livewire::test(TerminateRoleMemberships::class, $this->params)
        ->set('membershipsToTerminate', [$membership->id])
        ->set('terminationDate', today()->format('Y-m-d'))
        ->call('save')
        ->assertDispatched('toast-show', $warned);
});

test('the decision date follows the start date unless it is cleared', function (): void {
    Livewire::test(AddUserToRole::class, $this->params)
        ->set('start_date', '')
        ->set('decision_date', '2026-09-01')
        ->call('updateDecisionDate')
        ->assertSet('decision_date', '2026-09-01')
        ->set('start_date', '2026-10-01')
        ->call('updateDecisionDate')
        ->assertSet('decision_date', '2026-10-01');
});
