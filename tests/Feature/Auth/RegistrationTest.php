<?php

use App\Ldap\Community;
use App\Ldap\User as LdapUser;
use App\Models\ActivityLog;
use App\Models\User as DbUser;
use App\Support\Accounts\RegistrationLock;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Tests\Support\TestLdap;

/**
 * Registration is LDAP-backed and realm-bound: the RegisterUser Livewire
 * component (mounted at {realm}/register) validates the email domain against
 * that specific realm's registerable domains and, on success, creates the
 * account directly under its People branch and logs the user in. There is no
 * dedicated register-realm picker anymore - /register just redirects to the
 * shared /login picker, whose realm-specific login page links onward to
 * {realm}/register. The seeded example.test domain belongs to the "testcom"
 * community (docker/openldap/bootstrap).
 */
beforeEach(function (): void {
    // Unique per run so repeated local runs don't collide; removed in afterEach.
    $this->username = 'phpreg'.bin2hex(random_bytes(4));
    $this->password = 'Aa1!'.bin2hex(random_bytes(8));
    purgeRegisteredUser($this->username);
});

afterEach(function (): void {
    purgeRegisteredUser($this->username);
});

/** Delete the LDAP user a registration created. */
function purgeRegisteredUser(string $username): void
{
    TestLdap::findByUsername($username)?->delete();
}

test('the registration picker redirects to the shared login picker', function (): void {
    $this->get('/register')->assertRedirect(route('login'));
});

test('the realm-specific registration form can be reached directly', function (): void {
    $this->get(route('realm.register', ['realm' => 'testcom']))
        ->assertStatus(200)
        ->assertSeeLivewire('register-user');
});

test('the admin realm has no registration form', function (): void {
    $this->get(route('realm.register', ['realm' => 'admin']))->assertNotFound();
});

test('a valid registration persists every submitted field, joins the community and requires email verification', function (): void {
    // Fake only Registered so the email-verification listener stays quiet, while
    // the LDAP auth events that Auth::validate() relies on still fire.
    Event::fake([Registered::class]);

    $community = Community::findByUid('testcom');
    $email = $this->username.'@example.test';

    // Set email first: the component's updatedEmail() hook pre-fills the name
    // fields from the address, so our explicit values must be set afterwards.
    Livewire::test('register-user', ['realm' => $community])
        ->set('email', $email)
        ->set('first_name', 'Happy')
        ->set('last_name', 'Path')
        ->set('username', $this->username)
        ->set('password', $this->password)
        ->set('password_confirmation', $this->password)
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('realm.login', ['realm' => 'testcom']));

    // Every attribute the component writes must round-trip to the directory.
    $ldapUser = TestLdap::findByUsername($this->username);
    expect($ldapUser)->not->toBeNull()
        ->and($ldapUser->getFirstAttribute('uid'))->toBe($this->username)
        ->and($ldapUser->getFirstAttribute('givenName'))->toBe('Happy')
        ->and($ldapUser->getFirstAttribute('sn'))->toBe('Path')
        ->and($ldapUser->getFirstAttribute('cn'))->toBe('Happy Path')
        ->and($ldapUser->getFirstAttribute('mail'))->toBe($email);

    // The account joined the community that owns the registration domain -
    // membership is the location itself, so its entry lives directly under
    // that community's own People branch.
    expect($ldapUser->getDn())->toEndWith(','.$community->peopleDn());

    // ...and the database entry records that community as its realm.
    expect(DbUser::where('username', $this->username)->value('realm'))->toBe('testcom');

    // ...the Registered event fired, but the freshly registered user is not
    // logged in - they still need to verify their email first.
    Event::assertDispatched(Registered::class);
    $this->assertGuest();

    // nobody is logged in, the new account registered itself
    expect(ActivityLog::where('subject_id', $ldapUser->getConvertedGuid())->sole()->only(['action', 'actor_id']))
        ->toBe(['action' => 'member.registered', 'actor_id' => $ldapUser->getConvertedGuid()]);
});

test('registration is refused for a domain that is not registerable in this realm', function (): void {
    $community = Community::findByUid('testcom');

    Livewire::test('register-user', ['realm' => $community])
        ->set('first_name', 'Jon')
        ->set('last_name', 'Doe')
        ->set('username', 'jondoe')
        ->set('email', 'jon.doe@not-a-registerable-domain.invalid')
        ->set('password', 'Abcdef1$')
        ->set('password_confirmation', 'Abcdef1$')
        ->call('save')
        ->assertHasErrors('domain');
});

test('registration is refused for a domain registered to a different realm', function (): void {
    $demo = Community::findByUid('demo');

    Livewire::test('register-user', ['realm' => $demo])
        ->set('email', 'someone@example.test') // registered to testcom, not demo
        ->call('save')
        ->assertHasErrors('domain');
});

test('a quoted local part cannot smuggle in a registerable domain', function (): void {
    Livewire::test('register-user', ['realm' => Community::findByUid('testcom')])
        ->set('email', '"x@example.test@"@not-a-registerable-domain.invalid')
        ->call('save')
        ->assertHasErrors('domain');
});

test('the username may only contain lowercase url-safe characters', function (string $username): void {
    $community = Community::findByUid('testcom');

    Livewire::test('register-user', ['realm' => $community])
        ->set('username', $username)
        ->call('save')
        ->assertHasErrors('username');
})->with([
    'Not Allowed!', 'anastasia_szabó', 'emelie_mühlhans', 'straße',
    'starts with a digit' => '1max', 'starts with a dash' => '-max', 'starts with a dot' => '.max',
    'ends with a dot' => 'max.', 'double separator' => 'max..muster', 'mixed separators' => 'max_-muster',
    'longer than 20' => 'abcdefghijklmnopqrstu',
]);

test('reserved system and role names cannot be registered', function (string $username): void {
    Livewire::test('register-user', ['realm' => Community::findByUid('testcom')])
        ->set('username', $username)
        ->call('save')
        ->assertHasErrors('username')
        ->assertSee(__('validation.username_reserved'));
})->with(['root', 'sudo', 'docker', 'www-data', 'postmaster', 'admin', 'moderators']);

test('usernames of up to 20 characters with single separators are accepted', function (string $username): void {
    Livewire::test('register-user', ['realm' => Community::findByUid('testcom')])
        ->set('username', $username)
        ->call('save')
        ->assertHasNoErrors('username');
})->with(['max', 'max.mustermann', 'm-a_x.1', 'abcdefghijklmnopqrst']);

test('a username with a trailing line break is rejected', function (): void {
    Livewire::test('register-user', ['realm' => Community::findByUid('testcom')])
        ->set('username', "jondoe\n")
        ->call('save')
        ->assertHasErrors('username');
});

test('registration enforces the password policy', function (): void {
    $community = Community::findByUid('testcom');
    $short = 'Ab1$';             // too short
    $noUpper = 'abcdefghijk1$';  // no uppercase
    $noNumber = 'Abcdefghijkl$'; // no number
    $noSymbol = 'Abcdefghijk1';  // no symbol
    // Random so it's never reported as leaked by uncompromised()
    $valid = 'Aa1!'.bin2hex(random_bytes(8));

    Livewire::test('register-user', ['realm' => $community])
        ->set('password', $short)->call('save')->assertHasErrors('password')
        ->set('password', $noUpper)->call('save')->assertHasErrors('password')
        ->set('password', $noNumber)->call('save')->assertHasErrors('password')
        ->set('password', $noSymbol)->call('save')->assertHasErrors('password')
        ->set('password', $valid)
        ->set('password_confirmation', $valid)
        ->call('save')->assertHasNoErrors('password');
});

test('email and username are registered in lowercase', function (): void {
    Event::fake([Registered::class]);
    $email = $this->username.'@example.test';

    Livewire::test('register-user', ['realm' => Community::findByUid('testcom')])
        ->set('email', strtoupper($email))
        ->assertSet('email', $email)
        ->assertSet('username', $this->username)
        ->set('username', strtoupper($this->username))
        ->assertSet('username', $this->username)
        ->set('first_name', 'Lower')
        ->set('last_name', 'Case')
        ->set('password', $this->password)
        ->set('password_confirmation', $this->password)
        ->call('save')
        ->assertHasNoErrors();

    expect(TestLdap::findByUsername($this->username)?->getFirstAttribute('mail'))->toBe($email);
});

test('a dotted address prefills first name, last name and username', function (): void {
    Livewire::test('register-user', ['realm' => Community::findByUid('testcom')])
        ->set('email', 'max_peter.muster-mann@example.test')
        ->assertSet('first_name', 'Max Peter')
        ->assertSet('last_name', 'Muster-Mann')
        ->assertSet('username', 'maxpetermustermann');
});

test('an LDAP failure during registration is shown as an error', function (): void {
    failLdapWrites(LdapUser::class);

    Livewire::test('register-user', ['realm' => Community::findByUid('testcom')])
        ->set('email', $this->username.'@example.test')
        ->set('first_name', 'Happy')
        ->set('last_name', 'Path')
        ->set('username', $this->username)
        ->set('password', $this->password)
        ->set('password_confirmation', $this->password)
        ->call('save')
        ->assertHasErrors('username')
        ->assertNoRedirect();

    expect(TestLdap::findByUsername($this->username))->toBeNull();
});

test('a self-registered account stays locked in LDAP until its email is confirmed', function (): void {
    Notification::fake();

    $community = Community::findByUid('testcom');
    $email = $this->username.'@example.test';

    Livewire::test('register-user', ['realm' => $community])
        ->set('email', $email)
        ->set('first_name', 'Locked')
        ->set('last_name', 'Until')
        ->set('username', $this->username)
        ->set('password', $this->password)
        ->set('password_confirmation', $this->password)
        ->call('save')
        ->assertHasNoErrors();

    $lockedAt = fn (): mixed => LdapUser::query()->in($community->peopleDn())->select(['*', 'pwdAccountLockedTime'])
        ->where('uid', '=', $this->username)->first()?->getFirstAttribute('pwdAccountLockedTime');
    $dbUser = DbUser::where('username', $this->username)->where('realm', 'testcom')->firstOrFail();

    expect($lockedAt())->toBeString()->not->toBe(RegistrationLock::ADMIN_LOCK)
        ->and($dbUser->hasVerifiedEmail())->toBeFalse();

    // signing in before confirming resends the link, with the same answer a wrong password or unknown account gets
    $this->post(route('realm.login', ['realm' => 'testcom']), ['uid' => $this->username, 'password' => $this->password])
        ->assertSessionHasErrors(['uid' => __('auth.failed')]);
    $this->post(route('realm.login', ['realm' => 'testcom']), ['uid' => $this->username, 'password' => 'wrong-password'])
        ->assertSessionHasErrors(['uid' => __('auth.failed')]);
    $this->assertGuest();
    Notification::assertSentTo($dbUser, VerifyEmail::class);

    $this->get(URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
        'realm' => 'testcom', 'id' => $dbUser->id, 'hash' => sha1($email),
    ]))->assertRedirect();

    expect($lockedAt())->toBeNull();

    $this->post(route('realm.login', ['realm' => 'testcom']), ['uid' => $this->username, 'password' => $this->password]);
    $this->assertAuthenticated();
});

test('confirming an email does not lift an admin lock', function (): void {
    $community = newCommunity();
    $member = TestLdap::member($community);
    $member->forceFill(['email_verified_at' => null])->save();

    $entry = TestLdap::findByUsername($member->username);
    $entry->setAttribute('pwdAccountLockedTime', RegistrationLock::ADMIN_LOCK);
    $entry->save();

    $this->get(URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
        'realm' => $community->getShortCode(), 'id' => $member->id, 'hash' => sha1((string) $member->email),
    ]))->assertRedirect();

    expect(LdapUser::isLockedByUsername($member->username, $community->peopleDn()))->toBeTrue();
});
