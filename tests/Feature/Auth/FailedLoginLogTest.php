<?php

use App\Ldap\User as LdapUser;
use App\Models\ActivityLog;
use App\Support\Auth\LdapPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TestLdap;

uses(RefreshDatabase::class);

test('a failed login to an existing account is logged with the person, never the password', function (): void {
    $community = newCommunity();
    $user = TestLdap::member($community);

    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
        ->post(route('realm.login', $community), ['uid' => $user->email, 'password' => 'wrong-password'])
        ->assertSessionHasErrors('uid');

    $log = ActivityLog::where('action', 'login.failed')->sole();
    expect($log->realm)->toBe($community->getShortCode())
        ->and($log->subject_type)->toBe(LdapUser::class)
        ->and($log->subject_id)->toBe($user->uid)
        ->and($log->actor_type)->toBeNull()
        ->and($log->details)->toBe(['two_factor_code' => false])
        ->and(json_encode($log->getAttributes()))->not->toContain('wrong-password');
});

test('a failed login with an unknown name is not logged', function (): void {
    $community = newCommunity();

    $this->post(route('realm.login', $community), ['uid' => 'MyPassword123', 'password' => 'wrong-password'])
        ->assertSessionHasErrors('uid');

    expect(ActivityLog::where('action', 'like', 'login.%')->exists())->toBeFalse();
});

test('reaching the attempt limit is logged once', function (): void {
    $community = newCommunity();
    $user = TestLdap::member($community);

    foreach (range(1, 7) as $ignored) {
        $this->post(route('realm.login', $community), ['uid' => $user->username, 'password' => 'wrong-password']);
    }

    expect(ActivityLog::where('action', 'login.failed')->count())->toBe(5)
        ->and(ActivityLog::where('action', 'login.locked_out')->count())->toBe(1);
});

test('failed logins show an unknown actor in the activity log', function (): void {
    $community = newCommunity();
    $user = TestLdap::member($community);
    $this->post(route('realm.login', $community), ['uid' => $user->username, 'password' => 'wrong-password']);
    auth()->logout();
    actingAsAdmin($community);

    $this->get(route('realms.activity-log', ['realm' => $community->getShortCode()]))
        ->assertOk()
        ->assertSee(__('activity_log.actions.login.failed'))
        ->assertSee(__('activity_log.anonymous'))
        ->assertSee(__('activity_log.fields.two_factor_code'));
});

test('the next successful login tells the person about failed attempts since the last one, once', function (): void {
    $community = newCommunity();
    $username = 'failedlog'.bin2hex(random_bytes(4));
    $password = 'Aa1!'.bin2hex(random_bytes(6));
    $ldapUser = TestLdap::makeUser($username, $community);
    $ldapUser->userPassword = LdapPassword::hash($password);
    $ldapUser->save();
    $user = TestLdap::databaseUser($ldapUser, $community);
    $user->forceFill(['last_login_at' => now()->subDay()])->save();
    ActivityLog::forceCreate(['realm' => $community->getShortCode(), 'action' => 'login.failed', 'subject_type' => LdapUser::class, 'subject_id' => $user->uid, 'created_at' => now()->subDays(2)]);
    $login = fn (string $pw) => $this->post(route('realm.login', $community), ['uid' => $username, 'password' => $pw]);

    $login('wrong-password');
    $login('wrong-password');
    $login($password)->assertSessionHasNoErrors();

    $dashboard = route('realms.dashboard', ['realm' => $community->getShortCode()]);
    $this->get($dashboard)->assertOk()->assertSee(trans_choice('auth.failed_logins_since_last', 2, ['count' => 2]));
    $this->get($dashboard)->assertOk()->assertDontSee(trans_choice('auth.failed_logins_since_last', 2, ['count' => 2]));
});

test('a login without failed attempts shows no notice', function (): void {
    $community = newCommunity();
    $username = 'nofailed'.bin2hex(random_bytes(4));
    $password = 'Aa1!'.bin2hex(random_bytes(6));
    $ldapUser = TestLdap::makeUser($username, $community);
    $ldapUser->userPassword = LdapPassword::hash($password);
    $ldapUser->save();
    TestLdap::databaseUser($ldapUser, $community);

    $this->post(route('realm.login', $community), ['uid' => $username, 'password' => $password])->assertSessionHasNoErrors();

    expect(session('failed_login_attempts'))->toBeNull();
});
