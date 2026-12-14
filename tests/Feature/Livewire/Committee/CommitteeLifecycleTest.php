<?php

use App\Ldap\Committee;
use App\Livewire\Committee\EditCommittee;
use App\Livewire\Committee\NewCommittee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\TestLdap;

uses(RefreshDatabase::class);

test('a moderator can create a committee with its default roles', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    actingAsModerator($community);

    Livewire::test(NewCommittee::class, ['realm' => $community])
        ->set('ou', 'fsr')
        ->set('description', 'Fachschaftsrat')
        ->set('roles', ['member', 'head'])
        ->call('save')
        ->assertHasNoErrors();

    $committee = Committee::findByName($uid, 'fsr');
    expect($committee)->not->toBeNull()
        ->and($committee->getFirstAttribute('description'))->toBe('Fachschaftsrat')
        ->and($committee->roles()->where('cn', 'mitglied')->exists())->toBeTrue()
        ->and($committee->roles()->where('cn', 'leitung')->exists())->toBeTrue();
});

test('a committee can be created below a committee of the same realm', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $parent = TestLdap::makeCommittee($community);
    actingAsModerator($community);

    Livewire::test(NewCommittee::class, ['realm' => $community])
        ->set('ou', 'sub')
        ->set('description', 'Unterausschuss')
        ->set('parent_dn', $parent->getDn())
        ->call('save')
        ->assertHasNoErrors();

    expect(Committee::findByName($uid, 'sub')?->getDn())->toEndWith(','.$parent->getDn());
});

test('a committee cannot be created below a committee of another realm', function (): void {
    $community = newCommunity();
    $otherCommunity = newCommunity();
    $foreignParent = TestLdap::makeCommittee($otherCommunity);
    actingAsModerator($community);

    Livewire::test(NewCommittee::class, ['realm' => $community])
        ->set('ou', 'smuggled')
        ->set('description', 'Smuggled')
        ->set('parent_dn', $foreignParent->getDn())
        ->call('save')
        ->assertNotFound();

    expect(Committee::findByName($otherCommunity->getShortCode(), 'smuggled'))->toBeNull();
});

test('committee short names are validated', function (): void {
    $community = newCommunity();
    actingAsModerator($community);

    Livewire::test(NewCommittee::class, ['realm' => $community])
        ->set('ou', 'Not Valid!')
        ->set('description', 'whatever')
        ->call('save')
        ->assertHasErrors('ou');
});

test('a moderator can rename a committee', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    TestLdap::makeCommittee($community, 'fsr');
    actingAsModerator($community);

    Livewire::test(EditCommittee::class, ['realm' => $community, 'ou' => 'fsr'])
        ->set('description', 'Renamed Committee')
        ->call('save')
        ->assertHasNoErrors();

    expect(Committee::findByName($uid, 'fsr')->getFirstAttribute('description'))
        ->toBe('Renamed Committee');
});

test('a community moderator sees every committee as a selectable parent', function (): void {
    $community = newCommunity();
    $committeeA = TestLdap::makeCommittee($community, 'committee-a');
    $committeeB = TestLdap::makeCommittee($community, 'committee-b');
    actingAsModerator($community);

    $dns = array_keys(
        Livewire::test(NewCommittee::class, ['realm' => $community])->viewData('select_parents')
    );

    expect($dns)->toContain($committeeA->getDn())
        ->toContain($committeeB->getDn());
});

test('a committee short name that already exists in the realm is rejected', function (): void {
    $community = newCommunity();
    TestLdap::makeCommittee($community, 'fsr');
    actingAsModerator($community);

    Livewire::test(NewCommittee::class, ['realm' => $community])
        ->set('ou', 'fsr')
        ->set('description', 'Fachschaftsrat')
        ->call('save')
        ->assertHasErrors('ou');
});
