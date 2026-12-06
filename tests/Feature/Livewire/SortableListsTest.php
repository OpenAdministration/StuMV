<?php

use App\Livewire\Committee\ListRoleMembers;
use App\Livewire\Group\ListGroupMembers;
use App\Livewire\Group\ListGroups;
use App\Livewire\Realm\ListAdmins;
use App\Livewire\Realm\ListModerators;
use App\Livewire\Settings\Domain\ListDomains;
use App\Livewire\Settings\IdentityProvider\ListIdentityProviders;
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
    [ListGroupMembers::class, 'mail'],
    [ListGroups::class, 'description'],
    [ListAdmins::class, 'mail'],
    [ListModerators::class, 'mail'],
    [ListDomains::class, 'description'],
    [ListIdentityProviders::class, 'issuer'],
]);
