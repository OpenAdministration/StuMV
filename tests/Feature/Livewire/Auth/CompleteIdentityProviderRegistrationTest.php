<?php

use App\Ldap\User as LdapUser;
use App\Livewire\Auth\CompleteIdentityProviderRegistration;
use App\Models\ActivityLog;
use App\Models\IdentityProviderLink;
use App\Models\IdentityProviderSession;
use App\Models\RoleMembership;
use App\Models\User as DbUser;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Tests\Support\TestLdap;

/**
 * Mirrors tests/Feature/Auth/RegistrationTest.php's conventions: a real LDAP
 * account is created under the realm's People branch, so usernames are
 * randomised per test and purged in afterEach rather than relying on
 * RefreshDatabase (which wouldn't touch the directory anyway).
 */
beforeEach(function (): void {
    $this->username = 'idpreg'.bin2hex(random_bytes(4));
    purgeIdentityProviderRegisteredUser($this->username);
});

afterEach(function (): void {
    purgeIdentityProviderRegisteredUser($this->username);
});

function purgeIdentityProviderRegisteredUser(string $username): void
{
    TestLdap::findByUsername($username)?->delete();
}

/** Stash an "identity_provider_pending" session payload the same way OidcLoginController::callback does for a brand-new account. */
function stashIdentityProviderPending(string $realmUid, ?string $providerId, string $email, array $overrides = []): void
{
    test()->withSession(['identity_provider_pending' => array_merge([
        'realm' => $realmUid,
        'provider_id' => $providerId,
        'email' => $email,
        'given_name' => 'Ada',
        'family_name' => 'Lovelace',
        'claims' => ['email' => $email],
    ], $overrides)]);
}

test('the completion form is pre-filled from the stashed claims', function (): void {
    $community = newCommunity();
    $email = $this->username.'@example.test';
    stashIdentityProviderPending($community->getShortCode(), null, $email);

    Livewire::test(CompleteIdentityProviderRegistration::class, ['realm' => $community])
        ->assertSet('email', $email)
        ->assertSet('first_name', 'Ada')
        ->assertSet('last_name', 'Lovelace');
});

test('completing registration creates exactly one LDAP entry and database account, verified and logged in', function (): void {
    $community = newCommunity();
    $email = $this->username.'@example.test';
    stashIdentityProviderPending($community->getShortCode(), null, $email, ['email_verified' => true]);

    Livewire::test(CompleteIdentityProviderRegistration::class, ['realm' => $community])
        ->set('username', $this->username)
        ->set('first_name', 'Ada')
        ->set('last_name', 'Lovelace')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('realms.dashboard', ['realm' => $community->getShortCode()]));

    $ldapUser = TestLdap::findByUsername($this->username);
    expect($ldapUser)->not->toBeNull()
        ->and($ldapUser->getFirstAttribute('mail'))->toBe($email)
        ->and($ldapUser->getFirstAttribute('givenName'))->toBe('Ada')
        ->and($ldapUser->getFirstAttribute('sn'))->toBe('Lovelace')
        ->and($ldapUser->getDn())->toEndWith(','.$community->peopleDn());

    $dbUser = DbUser::where('username', $this->username)->first();
    expect($dbUser)->not->toBeNull()
        ->and($dbUser->realm)->toBe($community->getShortCode())
        ->and($dbUser->email_verified_at)->not->toBeNull()
        ->and(DbUser::where('email', $email)->count())->toBe(1)
        ->and(ActivityLog::where('subject_id', $dbUser->uid)->sole()->only(['action', 'actor_id']))
        ->toBe(['action' => 'member.registered', 'actor_id' => $dbUser->uid]);

    $this->assertAuthenticatedAs($dbUser);
});

test('an address the provider does not vouch for is verified by stumv', function (?bool $claim): void {
    Event::fake([Registered::class]);
    $community = newCommunity();
    $email = $this->username.'@example.test';
    stashIdentityProviderPending($community->getShortCode(), null, $email, $claim === null ? [] : ['email_verified' => $claim]);

    Livewire::test(CompleteIdentityProviderRegistration::class, ['realm' => $community])
        ->set('username', $this->username)
        ->set('first_name', 'Ada')
        ->set('last_name', 'Lovelace')
        ->call('save')
        ->assertHasNoErrors();

    expect(DbUser::where('username', $this->username)->value('email_verified_at'))->toBeNull();
    Event::assertDispatched(Registered::class);
})->with(['claim missing' => [null], 'claim false' => [false]]);

test('completing registration links the sub, so the next login needs no confirmation', function (): void {
    $community = newCommunity();
    $provider = makeIdentityProvider($community->getShortCode());
    $email = $this->username.'@example.test';
    stashIdentityProviderPending($community->getShortCode(), $provider->id, $email, [
        'claims' => ['email' => $email, 'sub' => 'external-123'],
    ]);

    Livewire::test(CompleteIdentityProviderRegistration::class, ['realm' => $community])
        ->set('username', $this->username)
        ->set('first_name', 'Ada')
        ->set('last_name', 'Lovelace')
        ->call('save')
        ->assertHasNoErrors();

    expect(IdentityProviderLink::where('provider_id', $provider->id)->where('external_sub', 'external-123')->value('user_id'))
        ->toBe(DbUser::where('username', $this->username)->value('id'));
});

test('completing registration also applies role mappings from the stashed claims', function (): void {
    $community = newCommunity();
    $committee = TestLdap::makeCommittee($community);
    $role = TestLdap::makeRole($committee);
    $provider = makeIdentityProvider($community->getShortCode());
    $provider->roleMappings()->create([
        'external_group' => 'stura-member',
        'committee_dn' => $committee->getDn(),
        'role_cn' => $role->getFirstAttribute('cn'),
    ]);
    $email = $this->username.'@example.test';
    stashIdentityProviderPending($community->getShortCode(), $provider->id, $email, [
        'claims' => ['email' => $email, 'groups' => ['stura-member']],
    ]);

    Livewire::test(CompleteIdentityProviderRegistration::class, ['realm' => $community])
        ->set('username', $this->username)
        ->set('first_name', 'Ada')
        ->set('last_name', 'Lovelace')
        ->call('save')
        ->assertHasNoErrors();

    expect(RoleMembership::where('username', $this->username)
        ->where('role_cn', $role->getFirstAttribute('cn'))
        ->where('committee_dn', $committee->getDn())
        ->count())->toBe(1);
});

test('completing registration records the sub->session mapping used for back-channel logout', function (): void {
    $community = newCommunity();
    $provider = makeIdentityProvider($community->getShortCode());
    $email = $this->username.'@example.test';
    stashIdentityProviderPending($community->getShortCode(), $provider->id, $email, [
        'claims' => ['email' => $email, 'sub' => 'external-123'],
    ]);

    Livewire::test(CompleteIdentityProviderRegistration::class, ['realm' => $community])
        ->set('username', $this->username)
        ->set('first_name', 'Ada')
        ->set('last_name', 'Lovelace')
        ->call('save')
        ->assertHasNoErrors();

    $mapping = IdentityProviderSession::where('provider_id', $provider->id)->where('external_sub', 'external-123')->first();

    expect($mapping)->not->toBeNull()
        ->and($mapping->session_id)->toBe(session()->getId());
});

test('the completion form requires a username, first and last name', function (): void {
    $community = newCommunity();
    stashIdentityProviderPending($community->getShortCode(), null, $this->username.'@example.test');

    Livewire::test(CompleteIdentityProviderRegistration::class, ['realm' => $community])
        ->set('username', '')
        ->set('first_name', '')
        ->set('last_name', '')
        ->call('save')
        ->assertHasErrors(['username' => 'required', 'first_name' => 'required', 'last_name' => 'required']);
});

test('the username may only contain lowercase url-safe characters', function (): void {
    $community = newCommunity();
    stashIdentityProviderPending($community->getShortCode(), null, $this->username.'@example.test');

    Livewire::test(CompleteIdentityProviderRegistration::class, ['realm' => $community])
        ->set('username', 'Not Allowed!')
        ->set('first_name', 'Ada')
        ->set('last_name', 'Lovelace')
        ->call('save')
        ->assertHasErrors('username');
});

test('the completion step cannot be reached without a pending identity-provider login', function (): void {
    $community = newCommunity();

    $this->get(route('identity-provider.register', ['realm' => $community->getShortCode()]))->assertNotFound();
});

test('a pending identity-provider login for a different realm cannot be completed here', function (): void {
    $community = newCommunity();
    $otherCommunity = newCommunity();
    stashIdentityProviderPending($otherCommunity->getShortCode(), null, $this->username.'@example.test');

    $this->get(route('identity-provider.register', ['realm' => $community->getShortCode()]))->assertNotFound();
});

test('an LDAP failure while completing registration is shown as an error', function (): void {
    $community = newCommunity();
    stashIdentityProviderPending($community->getShortCode(), null, $this->username.'@example.test');
    failLdapWrites(LdapUser::class);

    Livewire::test(CompleteIdentityProviderRegistration::class, ['realm' => $community])
        ->set('username', $this->username)
        ->set('first_name', 'Ada')
        ->set('last_name', 'Lovelace')
        ->call('save')
        ->assertHasErrors('username')
        ->assertNoRedirect();

    expect(DbUser::where('username', $this->username)->exists())->toBeFalse();
});
