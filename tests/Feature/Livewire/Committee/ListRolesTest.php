<?php

use App\Ldap\Role;
use App\Livewire\Committee\ListRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\TestLdap;

uses(RefreshDatabase::class);

test('sorting by another column starts ascending, the same column toggles', function (): void {
    $community = newCommunity();
    TestLdap::makeCommittee($community, 'fsr');
    actingAsModerator($community);

    Livewire::test(ListRoles::class, ['realm' => $community, 'ou' => 'fsr'])
        ->set('sortDirection', 'desc')
        ->call('sortBy', 'description')
        ->assertSet('sortField', 'description')
        ->assertSet('sortDirection', 'asc')
        ->call('sortBy', 'description')
        ->assertSet('sortDirection', 'desc');
});

test('a role is only deleted after typing its name, and closing the dialog forgets it', function (): void {
    $community = newCommunity();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    $role = TestLdap::makeRole($committee, 'kasse');
    actingAsModerator($community);

    Livewire::test(ListRoles::class, ['realm' => $community, 'ou' => 'fsr'])
        ->call('deletePrepare', 'kasse')
        ->set('deleteConfirmText', 'kase')
        ->call('deleteCommit')
        ->assertHasErrors('deleteConfirmText')
        ->call('close')
        ->assertSet('deleteRoleCn', '')
        ->assertSet('deleteRoleName', '');

    expect(Role::find($role->getDn()))->not->toBeNull();
});
