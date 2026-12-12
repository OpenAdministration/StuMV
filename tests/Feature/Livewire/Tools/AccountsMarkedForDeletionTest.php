<?php

use App\Livewire\Tools\AccountsMarkedForDeletion;
use App\Livewire\Tools\ToolsDashboard;
use App\Models\AccountDeletionMark;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Livewire\Livewire;
use Tests\Support\TestLdap;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config(['accounts.inactive_after_days' => 365]);
});

function markForDeletion(string $realm, string $username, string $email = 'old@example.org'): AccountDeletionMark
{
    return AccountDeletionMark::create([
        'ldap_uid' => fake()->uuid(),
        'realm' => $realm,
        'username' => $username,
        'email' => $email,
        'notified_at' => Date::now()->subDays(5),
        'delete_after' => Date::now()->addDays(25),
    ]);
}

test('lists the marked accounts of the realm only', function (): void {
    $community = newCommunity();
    $other = newCommunity();
    $ldap = TestLdap::makeUser(community: $community);
    markForDeletion($community->getShortCode(), $ldap->getFirstAttribute('uid'), 'kept@example.org');
    markForDeletion($other->getShortCode(), 'someoneelse', 'other@example.org');
    actingAsModerator($community);

    Livewire::test(AccountsMarkedForDeletion::class, ['realm' => $community])
        ->assertSee($ldap->getFirstAttribute('cn'))
        ->assertSee('kept@example.org')
        ->assertSee(Date::now()->addDays(25)->translatedFormat('d.m.Y'))
        ->assertDontSee('other@example.org');
});

test('admins get a link to the account settings, moderators do not', function (): void {
    $community = newCommunity();
    $ldap = TestLdap::makeUser(community: $community);
    markForDeletion($community->getShortCode(), $ldap->getFirstAttribute('uid'));
    $href = route('profile.account', ['realm' => $community->getShortCode(), 'username' => $ldap->getFirstAttribute('uid')]);

    actingAsAdmin($community);
    Livewire::test(AccountsMarkedForDeletion::class, ['realm' => $community])->assertSee($href);

    actingAsModerator($community);
    Livewire::test(AccountsMarkedForDeletion::class, ['realm' => $community])->assertDontSee($href);
});

test('shows a notice without marked accounts or while the cleanup is off', function (): void {
    $community = newCommunity();
    actingAsAdmin($community);

    Livewire::test(AccountsMarkedForDeletion::class, ['realm' => $community])
        ->assertSee(__('tools.no_accounts_marked_for_deletion'))
        ->assertDontSee(__('tools.marked_for_deletion_not_configured'));

    config(['accounts.inactive_after_days' => null]);
    Livewire::test(AccountsMarkedForDeletion::class, ['realm' => $community])
        ->assertSee(__('tools.marked_for_deletion_not_configured'));
});

test('the dashboard tile only appears while the cleanup is configured', function (): void {
    $community = newCommunity();
    actingAsAdmin($community);

    Livewire::test(ToolsDashboard::class, ['realm' => $community])
        ->assertSee(__('tools.marked_for_deletion_headline'));

    config(['accounts.inactive_after_days' => null]);
    Livewire::test(ToolsDashboard::class, ['realm' => $community])
        ->assertDontSee(__('tools.marked_for_deletion_headline'));
});

test('plain members cannot open the page', function (): void {
    $community = newCommunity();
    actingAsMember($community);

    $this->get(route('tools.marked-for-deletion', ['realm' => $community->getShortCode()]))->assertForbidden();
});
