<?php

use App\Ldap\User as LdapUser;
use App\Livewire\Tools\ImportUsersFromUniLdap;
use App\Models\ActivityLog;
use App\Models\User as DbUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LdapRecord\Connection;
use LdapRecord\Container;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\Support\TestLdap;

uses(RefreshDatabase::class);

/**
 * The component connects via LdapRecord's pre-configured "uni" connection
 * (config/ldap.php), and gates the feature on that connection's base_dn
 * being configured - there's no per-realm database row anymore.
 */
beforeEach(function (): void {
    config(['ldap.connections.uni.base_dn' => 'ou=People,dc=stumv,dc=de']);

    Container::addConnection(new Connection([
        'hosts' => config('ldap.connections.default.hosts'),
        'port' => config('ldap.connections.default.port'),
        'username' => config('ldap.connections.default.username'),
        'password' => config('ldap.connections.default.password'),
        'base_dn' => 'ou=People,dc=stumv,dc=de',
    ]), 'uni');
});

test('the page 404s when the uni LDAP connection has no base_dn configured', function (): void {
    config(['ldap.connections.uni.base_dn' => null]);
    $community = newCommunity();
    actingAsAdmin($community);

    Livewire::test(ImportUsersFromUniLdap::class, ['realm' => $community])
        ->assertStatus(404);
});

test('the feature is shown when the uni LDAP connection has a base_dn configured', function (): void {
    $community = newCommunity();
    actingAsAdmin($community);

    Livewire::test(ImportUsersFromUniLdap::class, ['realm' => $community])
        ->assertStatus(200);
});

test('searching for an email with no match in the university LDAP reports not found', function (): void {
    $community = newCommunity();
    actingAsAdmin($community);

    Livewire::test(ImportUsersFromUniLdap::class, ['realm' => $community])
        ->set('email', 'nobody-such-address@example.test')
        ->call('getUserData')
        ->assertSet('searchCompleted', true)
        ->assertSet('userNotFound', true);
});

test('an unreachable university LDAP connection is handled gracefully instead of crashing', function (): void {
    Container::addConnection(new Connection([
        'hosts' => ['127.0.0.1'],
        'port' => 1,
        'base_dn' => 'ou=People,dc=stumv,dc=de',
    ]), 'uni');

    $community = newCommunity();
    actingAsAdmin($community);

    Livewire::test(ImportUsersFromUniLdap::class, ['realm' => $community])
        ->set('email', 'someone@example.test')
        ->call('getUserData')
        ->assertSet('searchCompleted', true)
        ->assertSet('userNotFound', true);
});

test('email and username are lowercased as they are entered', function (): void {
    $community = newCommunity();
    actingAsAdmin($community);

    Livewire::test(ImportUsersFromUniLdap::class, ['realm' => $community])
        ->set('email', 'Max.Mustermann@Example.TEST')
        ->assertSet('email', 'max.mustermann@example.test')
        ->set('username', 'MaxMustermann')
        ->assertSet('username', 'maxmustermann');
});

test('a single match in the university LDAP prefills the form', function (): void {
    $uniUser = TestLdap::makeUser('max.muster-mann');
    $community = newCommunity();
    actingAsAdmin($community);

    Livewire::test(ImportUsersFromUniLdap::class, ['realm' => $community])
        ->set('email', $uniUser->getFirstAttribute('mail'))
        ->call('getUserData')
        ->assertSet('userNotFound', false)
        ->assertSet('firstname', 'Test')
        ->assertSet('lastname', 'User')
        ->assertSet('username', 'maxmustermann');
});

test('creating the account writes it to LDAP, provisions a verified database user and resets the form', function (): void {
    $uniUser = TestLdap::makeUser('erika.import');
    $community = newCommunity();
    actingAsAdmin($community);

    Livewire::test(ImportUsersFromUniLdap::class, ['realm' => $community])
        ->set('email', $uniUser->getFirstAttribute('mail'))
        ->call('getUserData')
        ->set('username', 'erika')
        ->set('firstname', 'Erika')
        ->set('lastname', 'Musterfrau')
        ->call('createUser')
        ->assertHasNoErrors()
        ->assertSet('email', '')
        ->assertSet('username', '');

    $ldapUser = LdapUser::query()->in($community->peopleDn())->where('uid', '=', 'erika')->first();
    expect($ldapUser?->getFirstAttribute('cn'))->toBe('Erika Musterfrau')
        ->and($ldapUser?->getFirstAttribute('mail'))->toBe('erika.import@example.test')
        ->and(DbUser::where('username', 'erika')->where('realm', $community->getShortCode())->first()?->email_verified_at)->not->toBeNull()
        ->and(ActivityLog::where('action', 'member.imported')->exists())->toBeTrue();
});

test('an account cannot be created without a match in the university LDAP', function (): void {
    $community = newCommunity();
    actingAsAdmin($community);

    Livewire::test(ImportUsersFromUniLdap::class, ['realm' => $community])
        ->set('email', 'made-up@example.test')
        ->set('username', 'madeup')
        ->set('firstname', 'Made')
        ->set('lastname', 'Up')
        ->call('createUser')
        ->assertHasErrors(['email']);

    expect(LdapUser::query()->in($community->peopleDn())->where('uid', '=', 'madeup')->exists())->toBeFalse();
});

test('an address changed after the lookup is not the one the account gets', function (): void {
    $uniUser = TestLdap::makeUser('erika.import');
    $community = newCommunity();
    actingAsAdmin($community);

    Livewire::test(ImportUsersFromUniLdap::class, ['realm' => $community])
        ->set('email', $uniUser->getFirstAttribute('mail'))
        ->call('getUserData')
        ->set('email', 'someone-else@example.test')
        ->set('username', 'erika')
        ->call('createUser')
        ->assertHasNoErrors();

    expect(LdapUser::query()->in($community->peopleDn())->where('uid', '=', 'erika')->first()?->getFirstAttribute('mail'))
        ->toBe('erika.import@example.test');
});

test('the looked-up address cannot be swapped by the client', function (): void {
    $community = newCommunity();
    actingAsAdmin($community);

    expect(fn () => Livewire::test(ImportUsersFromUniLdap::class, ['realm' => $community])->set('foundEmail', 'someone-else@example.test'))
        ->toThrow(CannotUpdateLockedPropertyException::class);
});

test('an LDAP error while creating the account is shown on the username', function (): void {
    $community = newCommunity();
    TestLdap::makeUser('erika', $community);
    $uniUser = TestLdap::makeUser('erika.other');
    actingAsAdmin($community);

    Livewire::test(ImportUsersFromUniLdap::class, ['realm' => $community])
        ->set('email', $uniUser->getFirstAttribute('mail'))
        ->call('getUserData')
        ->set('username', 'erika')
        ->call('createUser')
        ->assertHasErrors(['username']);
});
