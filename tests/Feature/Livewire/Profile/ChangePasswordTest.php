<?php

use App\Livewire\Profile\Account;
use App\Models\ActivityLog;
use App\Models\User;
use App\Providers\RouteServiceProvider;
use App\Support\Auth\LdapPassword;
use App\Support\Auth\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\TestLdap;

uses(RefreshDatabase::class);

function seedSessionFor(User $user, string $id): void
{
    DB::table('sessions')->insert(['id' => $id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp]);
}

/** Test accounts get a random password; changing one's own needs the current one. */
function givePassword(User $user): string
{
    $password = 'Zcur1!'.bin2hex(random_bytes(6));
    TestLdap::findByUsername($user->username)->fill(['userPassword' => LdapPassword::hash($password)])->save();

    return $password;
}

test('a user can change their own password and log in with it', function (): void {
    $community = newCommunity();
    $user = actingAsMember($community);
    $currentPassword = givePassword($user);
    $newPassword = 'Znew1!'.bin2hex(random_bytes(6));

    Livewire::test(Account::class, ['realm' => $community, 'username' => $user->username])
        ->set('current_password', $currentPassword)
        ->set('password', $newPassword)
        ->set('password_confirmation', $newPassword)
        ->call('changePassword')
        ->assertHasNoErrors();

    expect(ActivityLog::sole()->only(['action', 'subject_id', 'actor_id', 'details']))
        ->toBe(['action' => 'profile.password_changed', 'subject_id' => $user->uid, 'actor_id' => $user->uid, 'details' => null]);

    // Prove the directory really accepts the new password on bind.
    auth()->logout();
    $this->post('/'.$community->getShortCode().'/login', ['uid' => $user->username, 'password' => $newPassword])
        ->assertSessionHasNoErrors()
        ->assertRedirect(RouteServiceProvider::home($community->getShortCode()));
    $this->assertAuthenticated();
});

test('a super admin can change another user password', function (): void {
    $community = newCommunity();
    $target = TestLdap::member($community);
    actingAsSuperAdmin();
    $newPassword = 'Zsu1!'.bin2hex(random_bytes(6));

    Livewire::test(Account::class, ['realm' => $community, 'username' => $target->username])
        ->set('password', $newPassword)
        ->set('password_confirmation', $newPassword)
        ->call('changePassword')
        ->assertHasNoErrors();

    auth()->logout();
    $this->post('/'.$community->getShortCode().'/login', ['uid' => $target->username, 'password' => $newPassword])
        ->assertSessionHasNoErrors();
    $this->assertAuthenticated();
});

test('a realm admin can change another users password in their own realm', function (): void {
    $community = newCommunity();
    $target = TestLdap::member($community);
    actingAsAdmin($community);
    $newPassword = 'Zad1!'.bin2hex(random_bytes(6));

    Livewire::test(Account::class, ['realm' => $community, 'username' => $target->username])
        ->set('password', $newPassword)
        ->set('password_confirmation', $newPassword)
        ->call('changePassword')
        ->assertHasNoErrors();

    auth()->logout();
    $this->post('/'.$community->getShortCode().'/login', ['uid' => $target->username, 'password' => $newPassword])
        ->assertSessionHasNoErrors();
    $this->assertAuthenticated();
});

test('a realm admin cannot change a password in a different realm', function (): void {
    $adminRealm = newCommunity();
    $otherRealm = newCommunity();
    $target = TestLdap::member($otherRealm);
    actingAsAdmin($adminRealm);

    Livewire::test(Account::class, ['realm' => $otherRealm, 'username' => $target->username])
        ->assertForbidden();
});

test('a user cannot change someone else password', function (): void {
    $community = newCommunity();
    actingAsMember($community);
    $someoneElse = TestLdap::makeUser();

    Livewire::test(Account::class, ['realm' => $community, 'username' => $someoneElse->getFirstAttribute('uid')])
        ->assertForbidden();
});

test('the new password must meet the policy and be confirmed', function (): void {
    $community = newCommunity();
    $user = actingAsMember($community);

    Livewire::test(Account::class, ['realm' => $community, 'username' => $user->username])
        ->set('password', 'weak')
        ->set('password_confirmation', 'different')
        ->call('changePassword')
        ->assertHasErrors('password');
});

test('changing the own password ends the other sessions, but keeps the current one', function (): void {
    $community = newCommunity();
    $user = actingAsMember($community);
    $currentPassword = givePassword($user);
    seedSessionFor($user, session()->getId());
    seedSessionFor($user, 'other-'.bin2hex(random_bytes(8)));
    $rememberToken = $user->fresh()->remember_token;
    $newPassword = 'Znew1!'.bin2hex(random_bytes(6));

    Livewire::test(Account::class, ['realm' => $community, 'username' => $user->username])
        ->set('current_password', $currentPassword)
        ->set('password', $newPassword)
        ->set('password_confirmation', $newPassword)
        ->call('changePassword')
        ->assertHasNoErrors();

    expect(DB::table('sessions')->where('user_id', $user->id)->pluck('id')->all())->toBe([session()->getId()])
        ->and($user->fresh()->remember_token)->not->toBe($rememberToken);
});

test('an admin changing someone\'s password ends all of that person\'s sessions', function (): void {
    $community = newCommunity();
    $target = TestLdap::member($community);
    seedSessionFor($target, 'target-'.bin2hex(random_bytes(8)));
    $admin = actingAsAdmin($community);
    seedSessionFor($admin, session()->getId());
    $newPassword = 'Zad1!'.bin2hex(random_bytes(6));

    Livewire::test(Account::class, ['realm' => $community, 'username' => $target->username])
        ->set('password', $newPassword)
        ->set('password_confirmation', $newPassword)
        ->call('changePassword')
        ->assertHasNoErrors();

    expect(DB::table('sessions')->where('user_id', $target->id)->exists())->toBeFalse()
        ->and(DB::table('sessions')->where('user_id', $admin->id)->exists())->toBeTrue();
});

test('changing the own password requires the current one', function (): void {
    $community = newCommunity();
    $user = actingAsMember($community);
    $currentPassword = givePassword($user);
    $newPassword = 'Znew1!'.bin2hex(random_bytes(6));

    Livewire::test(Account::class, ['realm' => $community, 'username' => $user->username])
        ->set('current_password', 'wrong')
        ->set('password', $newPassword)
        ->set('password_confirmation', $newPassword)
        ->call('changePassword')
        ->assertHasErrors('current_password');

    expect(TestLdap::findByUsername($user->username)->checkPassword($currentPassword))->toBeTrue()
        ->and(ActivityLog::count())->toBe(0);
});

test('with two-factor authentication the current password needs the code too', function (): void {
    $community = newCommunity();
    $user = actingAsMember($community);
    $currentPassword = givePassword($user);
    $secret = Totp::generateSecret();
    TestLdap::findByUsername($user->username)->enableTotp($secret);
    $newPassword = 'Znew1!'.bin2hex(random_bytes(6));

    $component = Livewire::test(Account::class, ['realm' => $community, 'username' => $user->username])
        ->set('current_password', $currentPassword)
        ->set('password', $newPassword)
        ->set('password_confirmation', $newPassword)
        ->call('changePassword')
        ->assertHasErrors('current_password');

    $component->set('current_code', Totp::code($secret))
        ->call('changePassword')
        ->assertHasNoErrors();
});

test('profile urls with a username in other case do not exist', function (string $route): void {
    $community = newCommunity();
    $admin = actingAsAdmin($community);

    $this->get(route($route, ['realm' => $community->getShortCode(), 'username' => strtoupper($admin->username)]))
        ->assertNotFound();
})->with(['profile', 'profile.memberships', 'profile.memberships.export', 'profile.picture', 'profile.account', 'profile.linked-accounts', 'profile.sessions']);
