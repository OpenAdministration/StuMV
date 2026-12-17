<?php

use App\Ldap\Community;
use App\Livewire\Profile\LinkedAccounts;
use App\Models\ActivityLog;
use App\Models\IdentityProviderLink;
use App\Models\IdentityProviderSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\TestLdap;

uses(RefreshDatabase::class);

function linkedAccount(User $user, string $providerName = 'Hochschule', string $sub = 'sub-1'): IdentityProviderLink
{
    return IdentityProviderLink::create([
        'provider_id' => makeIdentityProvider($user->realm, $providerName)->id,
        'external_sub' => $sub,
        'user_id' => $user->id,
    ]);
}

function linkedAccountsPage(Community $community, User $user): Testable
{
    return Livewire::test(LinkedAccounts::class, ['realm' => $community, 'username' => $user->username]);
}

test('a user sees only their own linked accounts', function (): void {
    $community = newCommunity();
    $user = actingAsMember($community);
    linkedAccount($user, 'Hochschule', 'my-sub');
    linkedAccount(TestLdap::member($community), 'Fremder Anbieter', 'foreign-sub');

    $this->get(route('profile.linked-accounts', ['realm' => $community->getShortCode(), 'username' => $user->username]))
        ->assertOk()
        ->assertSee('Hochschule')
        ->assertSee('my-sub')
        ->assertDontSee('Fremder Anbieter')
        ->assertDontSee('foreign-sub');
});

test('unlinking removes the link, ends the sessions it opened and is logged', function (): void {
    $community = newCommunity();
    $user = actingAsMember($community);
    $link = linkedAccount($user);
    foreach (['via-link' => 'sub-1', 'via-other-sub' => 'sub-2', session()->getId() => 'sub-1'] as $id => $sub) {
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        IdentityProviderSession::create(['provider_id' => $link->provider_id, 'external_sub' => $sub, 'session_id' => $id]);
    }

    linkedAccountsPage($community, $user)
        ->call('unlinkPrepare', $link->id)
        ->assertSet('unlinkName', 'Hochschule')
        ->call('unlinkCommit')
        ->assertHasNoErrors()
        ->assertSee(__('profile.no_linked_accounts_found'));

    expect(IdentityProviderLink::count())->toBe(0)
        ->and(DB::table('sessions')->pluck('id')->all())->toEqualCanonicalizing(['via-other-sub', session()->getId()])
        ->and(IdentityProviderSession::where('session_id', 'via-link')->exists())->toBeFalse()
        ->and(ActivityLog::where('action', 'member.identity_provider_unlinked')->count())->toBe(1);
});

test('a user cannot unlink an account linked to someone else', function (): void {
    $community = newCommunity();
    $user = actingAsMember($community);
    $foreign = linkedAccount(TestLdap::member($community));

    linkedAccountsPage($community, $user)->call('unlinkPrepare', $foreign->id)->assertNotFound();

    expect($foreign->fresh())->not->toBeNull();
});

test('a user cannot open someone else\'s linked accounts', function (): void {
    $community = newCommunity();
    actingAsMember($community);

    linkedAccountsPage($community, TestLdap::member($community))->assertForbidden();
});

test('a realm admin can unlink a member\'s account', function (): void {
    $community = newCommunity();
    $member = TestLdap::member($community);
    $link = linkedAccount($member);
    actingAsAdmin($community);

    linkedAccountsPage($community, $member)
        ->call('unlinkPrepare', $link->id)
        ->call('unlinkCommit')
        ->assertHasNoErrors();

    expect(IdentityProviderLink::count())->toBe(0);
});

test('linked accounts can be sorted by provider', function (): void {
    $community = newCommunity();
    $user = actingAsMember($community);
    linkedAccount($user, 'Beta');
    linkedAccount($user, 'Alpha');

    $page = linkedAccountsPage($community, $user);
    expect($page->viewData('links')->pluck('provider_name')->all())->toBe(['Alpha', 'Beta']);

    $page->call('sortBy', 'provider_name');
    expect($page->viewData('links')->pluck('provider_name')->all())->toBe(['Beta', 'Alpha']);
});

test('the tab only shows in realms with an identity provider', function (): void {
    $community = newCommunity();
    $user = actingAsMember($community);
    $url = route('profile', ['realm' => $community->getShortCode(), 'username' => $user->username]);

    $this->get($url)->assertOk()->assertDontSee(__('profile.linked_accounts'));

    makeIdentityProvider($community->getShortCode());
    $this->get($url)->assertSee(__('profile.linked_accounts'));
});
