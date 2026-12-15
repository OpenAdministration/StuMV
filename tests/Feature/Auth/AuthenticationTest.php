<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use LdapRecord\LdapRecordException;
use Tests\Support\TestLdap;

uses(RefreshDatabase::class);

test('login screen can be rendered', function (): void {
    $this->get('/login')->assertStatus(200);
});

test('a regular realm\'s login page links to registration', function (): void {
    $community = newCommunity();

    $this->get(route('realm.login', ['realm' => $community->getShortCode()]))
        ->assertSee(__('auth.sign_up_prompt'));
});

test('the login page shows enabled identity providers with their logo', function (): void {
    $community = newCommunity();
    makeIdentityProvider($community->getShortCode(), 'With Logo')->forceFill(['logo_id' => 'logo.webp'])->save();
    makeIdentityProvider($community->getShortCode(), 'Without Logo');
    makeIdentityProvider($community->getShortCode(), 'Switched Off', enabled: false);

    $this->get(route('realm.login', ['realm' => $community->getShortCode()]))
        ->assertSee(['With Logo', 'Without Logo', 'storage/identity-provider-logos/logo.webp'])
        ->assertDontSee('Switched Off');
});

test('the admin realm\'s login page has no registration link', function (): void {
    $this->get(route('realm.login', ['realm' => 'admin']))
        ->assertDontSee(__('auth.sign_up_prompt'));
});

test('login is rejected for an unknown user', function (): void {
    $community = newCommunity();

    // The login form posts `uid` (see LoginRequest); no such user exists in LDAP.
    $this->post('/'.$community->getShortCode().'/login', [
        'uid' => 'nobody-'.uniqid(),
        'password' => 'wrong-password',
    ])->assertSessionHasErrors('uid');

    $this->assertGuest();
});

test('login validation requires a uid and password', function (): void {
    $community = newCommunity();

    $this->post('/'.$community->getShortCode().'/login', [])->assertSessionHasErrors(['uid', 'password']);

    $this->assertGuest();
});

test('logging out through {realm}/logout redirects to that same realm\'s login page', function (): void {
    $community = newCommunity();
    // A superadmin's own account realm is "admin" - proves the redirect
    // follows the URL's realm, not the account's own record.
    actingAsSuperAdmin();

    $this->post('/'.$community->getShortCode().'/logout')
        ->assertRedirect(route('realm.login', ['realm' => $community->getShortCode()]));

    $this->assertGuest();
});

test('the {realm}/logout confirmation page defaults its redirect to that same realm\'s login page', function (): void {
    $community = newCommunity();
    actingAsMember($community);

    $this->get('/'.$community->getShortCode().'/logout')->assertSee(
        urlencode(route('realm.login', ['realm' => $community->getShortCode()])),
        false,
    );
});

test('logging out through the realm-less route redirects to that user\'s own realm login page', function (): void {
    $community = newCommunity();
    actingAsMember($community);

    $this->post('/logout')->assertRedirect(route('realm.login', ['realm' => $community->getShortCode()]));

    $this->assertGuest();
});

test('the realm-less logout confirmation page defaults its redirect to that user\'s own realm login page', function (): void {
    $community = newCommunity();
    actingAsMember($community);

    $this->get('/logout')->assertSee(
        urlencode(route('realm.login', ['realm' => $community->getShortCode()])),
        false,
    );
});

test('logging out only redirects within this app', function (string $target, bool $kept): void {
    $community = newCommunity();
    actingAsMember($community);
    $login = route('realm.login', ['realm' => $community->getShortCode()]);
    $target = str_replace('{app}', rtrim(url('/'), '/'), $target);

    $this->get('/'.$community->getShortCode().'/logout?redirect_uri='.urlencode($target))
        ->assertSee(urlencode($kept ? $target : $login), false);

    $this->post('/'.$community->getShortCode().'/logout?redirect_uri='.urlencode($target))
        ->assertRedirect($kept ? $target : $login);
})->with([
    'a path' => ['/demo/profile', true],
    'an address of this app' => ['{app}/demo/profile', true],
    'another site' => ['https://phish.example/login', false],
    'a lookalike host' => ['{app}.phish.example/login', false],
    'protocol-relative' => ['//phish.example/login', false],
    'backslash' => ['/\\phish.example/login', false],
    'a tab browsers strip' => ["/\t/phish.example/login", false],
    'javascript' => ['javascript:alert(1)', false],
]);

test('after five failed attempts further logins are throttled', function (): void {
    $community = newCommunity();
    $user = TestLdap::member($community);
    $attempt = fn () => $this->post(route('realm.login', $community), ['uid' => $user->username, 'password' => 'wrong-password']);

    foreach (range(1, 5) as $ignored) {
        $attempt()->assertSessionHasErrors(['uid' => __('auth.failed')]);
    }

    $attempt()->assertSessionHasErrors('uid');
    expect(session('errors')->first('uid'))->toStartWith(Str::before(__('auth.throttle'), ':seconds'));
});

test('failed attempts from many addresses are throttled per account, username and email alike', function (): void {
    $community = newCommunity();
    $user = TestLdap::member($community);
    $attempt = fn (int $i, string $login) => $this->withServerVariables(['REMOTE_ADDR' => "198.51.100.{$i}"])
        ->post(route('realm.login', $community), ['uid' => $login, 'password' => 'wrong-password']);

    foreach (range(1, 10) as $i) {
        $attempt($i, $i % 2 === 0 ? $user->username : $user->email)->assertSessionHasErrors(['uid' => __('auth.failed')]);
    }

    $attempt(99, strtoupper($user->email))->assertSessionHasErrors('uid');
    expect(session('errors')->first('uid'))->toStartWith(Str::before(__('auth.throttle'), ':seconds'));
});

test('failed attempts against many accounts from one address are throttled per address', function (): void {
    $community = newCommunity();
    $attempt = fn (string $login) => $this->post(route('realm.login', $community), ['uid' => $login, 'password' => 'Spring2026!']);

    foreach (range(1, 50) as $i) {
        $attempt("sprayed{$i}")->assertSessionHasErrors(['uid' => __('auth.failed')]);
    }

    $attempt('sprayed51')->assertSessionHasErrors('uid');
    expect(session('errors')->first('uid'))->toStartWith(Str::before(__('auth.throttle'), ':seconds'));
});

test('picking a realm leads to its login page, and logged-in users skip both pages', function (): void {
    $community = newCommunity();

    $this->post('/login', ['realm' => $community->getShortCode()])
        ->assertRedirect(route('realm.login', ['realm' => $community->getShortCode()]));
    $this->post('/login')->assertSessionHasErrors('realm');

    actingAsMember($community);
    $this->get('/login')->assertRedirect();
    $this->get(route('realm.login', ['realm' => $community->getShortCode()]))->assertRedirect();
});

test('an LDAP error during login counts as a failed attempt', function (): void {
    $community = newCommunity();
    $auth = Mockery::mock(resolve('auth'));
    $auth->shouldReceive('attempt')->andThrow(new LdapRecordException('TLS error'));
    app()->instance('auth', $auth);
    Auth::swap($auth);

    $this->post('/'.$community->getShortCode().'/login', ['uid' => 'someone', 'password' => 'whatever'])
        ->assertSessionHasErrors('uid');
});
