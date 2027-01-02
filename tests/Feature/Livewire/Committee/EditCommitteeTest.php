<?php

use App\Ldap\Community;
use App\Livewire\Committee\EditCommittee;
use App\Livewire\Committee\NewCommittee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

test('renders the edit form for a seeded committee', function (): void {
    actingAsModerator('demo');

    Livewire::test(EditCommittee::class, ['realm' => Community::findByUid('demo'), 'ou' => 'FSR'])
        ->assertStatus(200)
        ->assertSet('ou', 'FSR');
});

test('saving returns to the page the edit page was opened from', function (): void {
    actingAsModerator('demo');
    $community = Community::findByUid('demo');
    $list = route('committees.list', ['realm' => 'demo']);
    session()->setPreviousUrl($list);

    Livewire::test(EditCommittee::class, ['realm' => $community, 'ou' => 'FSR'])
        ->assertSet('backUrl', $list)
        ->call('save')
        ->assertRedirect($list);
});

test('without a previous page saving returns to the committee', function (): void {
    actingAsModerator('demo');
    $community = Community::findByUid('demo');
    session()->setPreviousUrl('https://elsewhere.example/');

    Livewire::test(EditCommittee::class, ['realm' => $community, 'ou' => 'FSR'])
        ->call('save')
        ->assertRedirect(route('committees.roles', ['realm' => 'demo', 'ou' => 'FSR']));
});

test('cancelling a new sub-committee returns to the page it was opened from', function (): void {
    actingAsModerator('demo');
    $roles = route('committees.roles', ['realm' => 'demo', 'ou' => 'FSR']);
    session()->setPreviousUrl($roles);

    Livewire::test(NewCommittee::class, ['realm' => Community::findByUid('demo')])
        ->assertSet('backUrl', $roles)
        ->assertSee($roles);
});
