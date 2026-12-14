<?php

use App\Ldap\Committee;
use App\Ldap\Community;
use App\Ldap\Group;
use App\Livewire\Committee\ListCommitteeModerators;
use App\Livewire\Committee\ListCommitteesTree;
use App\Livewire\Committee\ListRoleMembers;
use App\Livewire\Group\ListGroups;
use App\Livewire\Mailman\ListGroupMailmanLists;
use App\Livewire\Mailman\MailmanDomains;
use App\Livewire\Profile\Account;
use App\Livewire\Realm\LdapSyncStatus;
use App\Livewire\Realm\ListActivityLogs;
use App\Livewire\Realm\ListAdmins;
use App\Livewire\Realm\ListMembers;
use App\Livewire\Realm\ListModerators;
use App\Livewire\Realm\ListRealms;
use App\Livewire\Settings\Oidc\ListOidcClients;
use App\Livewire\SyncLdap;
use App\Livewire\SyncMailman;
use App\Models\ActivityLog;
use App\Support\Sync\LdapSyncState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\RefreshToken;
use Laravel\Passport\Token;
use Livewire\Livewire;
use Tests\Support\TestLdap;

uses(RefreshDatabase::class);

test('a committee subtree can be unfolded and folded again, and deleting needs the exact short name', function (): void {
    $community = newCommunity();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    actingAsSuperAdmin();

    Livewire::test(ListCommitteesTree::class, ['realm' => $community])
        ->call('toggleChildren', $committee->getDn())
        ->assertSet('unfolded', [$committee->getDn()])
        ->call('toggleChildren', $committee->getDn())
        ->assertSet('unfolded', [])
        ->call('confirmDeleteCommittee', $committee->getDn())
        ->set('deleteConfirmText', 'fs')
        ->call('deleteCommittee')
        ->assertHasErrors('deleteConfirmText');

    expect(Committee::find($committee->getDn()))->not->toBeNull();
});

test('deleting a group needs its exact name', function (): void {
    $community = newCommunity();
    $group = TestLdap::makeGroup($community, 'newsletter');
    actingAsAdmin($community);

    Livewire::test(ListGroups::class, ['realm' => $community])
        ->call('deletePrepare', $community->getShortCode(), 'newsletter')
        ->set('deleteConfirmText', 'news')
        ->call('deleteCommit')
        ->assertHasErrors('deleteConfirmText');

    expect(Group::find($group->getDn()))->not->toBeNull();
});

test('removal is not prepared for someone who does not hold the role', function (string $component, string $property, array $params): void {
    $community = newCommunity();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    $committee->moderatorsGroup();
    $member = TestLdap::member($community);
    actingAsAdmin($community);

    Livewire::test($component, ['realm' => $community, ...$params])
        ->call('deletePrepare', $member->username)
        ->assertSet($property, '');
})->with([
    'realm admin' => [ListAdmins::class, 'deleteAdminUsername', []],
    'realm moderator' => [ListModerators::class, 'deleteMemberUsername', []],
    'committee moderator' => [ListCommitteeModerators::class, 'deleteModeratorUsername', ['ou' => 'fsr']],
]);

test('removing an unknown member prepares nothing, and closing the dialog forgets the selection', function (): void {
    $community = newCommunity();
    $member = TestLdap::member($community);
    actingAsSuperAdmin();

    Livewire::test(ListMembers::class, ['realm' => $community])
        ->call('removePrepare', 'nobody-here')
        ->assertSet('deleteMemberUsername', '')
        ->call('removePrepare', $member->username)
        ->assertSet('deleteMemberUsername', $member->username)
        ->call('close')
        ->assertSet('deleteMemberUsername', '')
        ->assertSet('deleteMemberName', '');
});

test('a realm can be entered from the realm list, and its dialog closed', function (): void {
    $community = newCommunity();
    actingAsSuperAdmin();

    Livewire::test(ListRealms::class)
        ->call('close')
        ->assertDispatched('modal-close')
        ->call('enter', $community->getShortCode())
        ->assertRedirect(route('realms.dashboard', ['realm' => $community->getShortCode()]));
});

test('switching between active and all role members goes back to the first page', function (): void {
    $community = newCommunity();
    TestLdap::makeRole(TestLdap::makeCommittee($community, 'fsr'), 'mitglied');
    actingAsModerator($community);

    Livewire::test(ListRoleMembers::class, ['realm' => $community, 'ou' => 'fsr', 'cn' => 'mitglied'])
        ->set('paginators.page', 3)
        ->set('showOnlyActive', false)
        ->assertSet('paginators.page', 1);
});

test('confirming the current lock state changes nothing', function (): void {
    $community = newCommunity();
    $member = TestLdap::member($community);
    actingAsAdmin($community);

    Livewire::test(Account::class, ['realm' => $community, 'username' => $member->username])
        ->set('userIsActive', true)
        ->assertHasNoErrors();

    expect($member->ldap()->fresh()->hasAttribute('pwdAccountLockedTime'))->toBeFalse()
        ->and(ActivityLog::count())->toBe(0);
});

test('the LDAP sync status shows an error when it cannot be determined', function (): void {
    $community = newCommunity();
    actingAsAdmin($community);
    $state = Mockery::mock(LdapSyncState::class);
    $state->shouldReceive('for')->andThrow(new RuntimeException('LDAP is down'));
    app()->instance(LdapSyncState::class, $state);
    Log::spy();

    Livewire::withoutLazyLoading()->test(LdapSyncStatus::class, ['uid' => $community->getShortCode()])->assertOk();

    Log::shouldHaveReceived('warning')->with('LDAP sync status failed', Mockery::on(fn (array $context): bool => $context['exception'] === 'LDAP is down'));
});

test('an unreadable date filter is ignored', function (): void {
    $community = newCommunity();
    actingAsAdmin($community);

    Livewire::test(ListActivityLogs::class, ['realm' => $community])
        ->set('from', 'not-a-date')
        ->assertOk();
});

test('the LDAP preview is empty when nothing would change', function (): void {
    $community = newCommunity();
    actingAsAdmin($community);

    Livewire::test(SyncLdap::class, ['uid' => $community->getShortCode()])
        ->call('loadSyncPreview')
        ->assertSet('preview', ['roles' => [], 'groups' => []]);
});

test('a Mailman sync that throws is reported as failed', function (): void {
    config(['services.mailman.api_url' => 'http://mailman.test/3.1']);
    $community = newCommunity();
    $group = TestLdap::makeGroup($community, 'newsletter');
    $mapping = makeMailmanList(['realm' => $community->getShortCode(), 'mailman_list_id' => 'newsletter.lists.example.org'], [$group->getDn()]);
    actingAsAdmin($community);
    Artisan::shouldReceive('call')->andThrow(new RuntimeException('Mailman is down'));
    Artisan::shouldReceive('output')->andReturn('');
    $failed = fn (string $name, array $params): bool => $params['dataset']['variant'] === 'danger';

    Livewire::test(SyncMailman::class, ['uid' => $community->getShortCode()])
        ->call('syncMailman')
        ->assertDispatched('toast-show', $failed);
    Livewire::test(ListGroupMailmanLists::class, ['realm' => $community])
        ->call('syncList', $mapping->id)
        ->assertDispatched('toast-show', $failed);
});

test('the Mailman domain page copes with Mailman being unreachable', function (): void {
    config(['services.mailman.api_url' => 'http://mailman.test/3.1', 'services.mailman.list_creation' => true]);
    Http::fake(['*' => Http::response('', 500)]);
    Log::spy();
    actingAsSuperAdmin();

    Livewire::test(MailmanDomains::class, ['realm' => Community::findByUid('admin')])->assertOk();

    Log::shouldHaveReceived('warning')->with(Mockery::pattern('/could not fetch domains/'));
});

test('revoking a client also revokes its access and refresh tokens', function (): void {
    $community = newCommunity();
    $user = TestLdap::member($community);
    actingAsAdmin($community);
    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('My SSO App', ['https://app.example.com/callback']);
    $client->forceFill(['community_uid' => $community->getShortCode()])->save();
    $token = Token::create(['id' => Str::random(80), 'user_id' => $user->id, 'client_id' => $client->id, 'scopes' => ['openid'], 'revoked' => false, 'expires_at' => now()->addHour()]);
    $refreshToken = RefreshToken::create(['id' => Str::random(80), 'access_token_id' => $token->id, 'revoked' => false, 'expires_at' => now()->addDay()]);

    Livewire::test(ListOidcClients::class, ['realm' => $community])
        ->call('revokePrepare', $client->id)
        ->call('revokeCommit');

    expect($token->fresh()->revoked)->toBeTrue()
        ->and($refreshToken->fresh()->revoked)->toBeTrue();
});
