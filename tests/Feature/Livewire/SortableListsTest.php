<?php

use App\Livewire\Committee\ListRoleMembers;
use App\Livewire\Group\ListGroupMembers;
use App\Livewire\Group\ListGroups;
use App\Livewire\Profile\Sessions;
use App\Livewire\Realm\ListAdmins;
use App\Livewire\Realm\ListModerators;
use App\Livewire\Settings\Api\ListApiClients;
use App\Livewire\Settings\Domain\ListDomains;
use App\Livewire\Settings\IdentityProvider\ListIdentityProviders;
use App\Livewire\Settings\Oidc\ListOidcClients;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\TestLdap;

uses(RefreshDatabase::class);

test('sorting by another column starts ascending, the same column again toggles', function (string $component, string $field): void {
    $community = newCommunity();
    TestLdap::makeRole(TestLdap::makeCommittee($community, 'fsr'), 'mitglied');
    TestLdap::makeGroup($community, 'newsletter');
    actingAsAdmin($community);
    $params = match ($component) {
        ListRoleMembers::class => ['ou' => 'fsr', 'cn' => 'mitglied'],
        ListGroupMembers::class => ['cn' => 'newsletter'],
        default => [],
    };

    $test = Livewire::test($component, ['realm' => $community, ...$params]);
    // lazy lists only sort once loaded
    if (method_exists($component, 'loadMembers')) {
        $test->call('loadMembers');
    }

    $test->set('sortDirection', 'desc')
        ->call('sortBy', $field)
        ->assertSet('sortField', $field)
        ->assertSet('sortDirection', 'asc')
        ->call('sortBy', $field)
        ->assertSet('sortDirection', 'desc')
        ->assertOk();
})->with([
    [ListRoleMembers::class, 'from'],
    [ListGroupMembers::class, 'cn'],
    [ListGroups::class, 'description'],
    [ListAdmins::class, 'cn'],
    [ListModerators::class, 'cn'],
    [ListDomains::class, 'dc'],
    [ListIdentityProviders::class, 'enabled'],
]);

test('sorting ignores columns the table does not offer', function (): void {
    $community = newCommunity();
    actingAsAdmin($community);

    Livewire::test(ListAdmins::class, ['realm' => $community])
        ->call('sortBy', 'userPassword')
        ->assertSet('sortField', 'cn')
        ->assertOk();
});

test('tampered sort state falls back instead of failing', function (string $component): void {
    $community = newCommunity();
    actingAsAdmin($community);

    Livewire::test($component, ['realm' => $community])
        ->set('sortField', 'nope; drop table users')
        ->set('sortDirection', 'sideways')
        ->assertOk();
})->with([
    ListOidcClients::class,
    ListApiClients::class,
    ListIdentityProviders::class,
    ListGroups::class,
]);

test('tampered sort state falls back on the sessions page', function (): void {
    $community = newCommunity();
    $user = TestLdap::member($community);
    $this->actingAs($user);

    Livewire::test(Sessions::class, ['realm' => $community, 'username' => $user->username])
        ->set('sortField', 'payload')
        ->set('sortDirection', 'sideways')
        ->assertOk();
});
