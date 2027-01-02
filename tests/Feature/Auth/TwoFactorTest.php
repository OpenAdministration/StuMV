<?php

use App\Enums\TwoFactorMode;
use App\Ldap\Community;
use App\Ldap\User as LdapUser;
use App\Livewire\Auth\SetUpTwoFactor;
use App\Livewire\Profile\TwoFactor;
use App\Livewire\Realm\ListMembers;
use App\Livewire\Settings\EditRealm;
use App\Models\ActivityLog;
use App\Models\Realm;
use App\Models\RealmSecuritySetting;
use App\Models\User;
use App\Notifications\TwoFactorChanged;
use App\Providers\RouteServiceProvider;
use App\Support\Auth\LdapPassword;
use App\Support\Auth\Totp;
use App\Support\Auth\TwoFactorEnforcement;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Laravel\Passport\ClientRepository;
use Livewire\Livewire;
use Tests\Support\TestLdap;

const TWO_FACTOR_PASSWORD = 'Aa1!two-factor-test';

function memberWithPassword(Community $community): User
{
    $ldap = TestLdap::makeUser(community: $community);
    $ldap->setAttribute('userPassword', LdapPassword::hash(TWO_FACTOR_PASSWORD));
    $ldap->save();

    return TestLdap::databaseUser($ldap, $community);
}

function enrolledMember(Community $community): array
{
    $user = memberWithPassword($community);
    $secret = Totp::generateSecret();
    $user->ldap()->enableTotp($secret);

    return [$user, $secret];
}

function setTwoFactorMode(Community $community, TwoFactorMode $mode): void
{
    RealmSecuritySetting::updateOrCreate(['realm' => $community->getShortCode()], ['two_factor_mode' => $mode]);
}

describe('ldap token', function (): void {
    test('a bind needs password and code once a token is enabled, only the password after removal', function (): void {
        $community = newCommunity();
        [$user, $secret] = enrolledMember($community);
        $ldap = $user->ldap();

        expect($ldap->hasTotp())->toBeTrue()
            ->and($ldap->checkPassword(TWO_FACTOR_PASSWORD))->toBeFalse()
            ->and($ldap->checkPassword(TWO_FACTOR_PASSWORD.Totp::code($secret)))->toBeTrue();

        $ldap->disableTotp();

        expect($ldap->hasTotp())->toBeFalse()
            ->and(LdapUser::query()->find($ldap->getDn())->hasTotp())->toBeFalse()
            ->and($ldap->checkPassword(TWO_FACTOR_PASSWORD))->toBeTrue();
    });

    test('a code cannot be used twice', function (): void {
        $community = newCommunity();
        [$user, $secret] = enrolledMember($community);
        $code = Totp::code($secret);

        expect($user->ldap()->checkPassword(TWO_FACTOR_PASSWORD.$code))->toBeTrue()
            ->and($user->ldap()->checkPassword(TWO_FACTOR_PASSWORD.$code))->toBeFalse();
    });

    test('the service account cannot read the secret back', function (): void {
        $community = newCommunity();
        [$user] = enrolledMember($community);

        $entry = LdapUser::query()->select(['*', 'oathSecret'])->find($user->ldap()->getDn());

        expect($entry->hasAttribute('oathSecret'))->toBeFalse();
    });
});

describe('login', function (): void {
    test('an account without a token logs in with the password alone', function (): void {
        $community = newCommunity();
        $user = memberWithPassword($community);

        $this->post(route('realm.login', ['realm' => $community->getShortCode()]), ['uid' => $user->username, 'password' => TWO_FACTOR_PASSWORD])
            ->assertRedirect(RouteServiceProvider::home($community->getShortCode()));

        $this->assertAuthenticatedAs($user);
        expect(session('auth_methods'))->toBe(['pwd']);
    });

    test('the login stores neither the ldap password hash nor one of the password in the database', function (): void {
        $community = newCommunity();
        $user = memberWithPassword($community);
        $ldapHash = (string) $user->ldap()->getFirstAttribute('userPassword');

        $this->post(route('realm.login', ['realm' => $community->getShortCode()]), ['uid' => $user->username, 'password' => TWO_FACTOR_PASSWORD]);

        $stored = $user->fresh()->password;
        expect($ldapHash)->not->toBe('')
            ->and($stored)->not->toBe($ldapHash)
            ->and(password_verify(TWO_FACTOR_PASSWORD, $stored))->toBeFalse();
    });

    test('an account with a token logs in with password and code', function (): void {
        $community = newCommunity();
        [$user, $secret] = enrolledMember($community);
        $realm = $community->getShortCode();

        $this->post(route('realm.login', ['realm' => $realm]), ['uid' => $user->username, 'password' => TWO_FACTOR_PASSWORD, 'code' => Totp::code($secret)])
            ->assertRedirect(RouteServiceProvider::home($realm));

        $this->assertAuthenticatedAs($user);
        expect(session('auth_methods'))->toBe(['pwd', 'otp']);
    });

    test('a password split into password and code field does not count as a second factor', function (): void {
        $community = newCommunity();
        $ldap = TestLdap::makeUser(community: $community);
        $ldap->setAttribute('userPassword', LdapPassword::hash('Aa1!digits123456'));
        $ldap->save();
        $user = TestLdap::databaseUser($ldap, $community);

        $this->post(route('realm.login', ['realm' => $community->getShortCode()]), ['uid' => $user->username, 'password' => 'Aa1!digits', 'code' => '123456'])
            ->assertRedirect(RouteServiceProvider::home($community->getShortCode()));

        $this->assertAuthenticatedAs($user);
        expect(session('auth_methods'))->toBe(['pwd']);
    });

    test('the login page asks for the code up front', function (): void {
        $this->get(route('realm.login', ['realm' => newCommunity()->getShortCode()]))
            ->assertOk()
            ->assertSee('one-time-code', false);
    });

    test('a missing code fails like a wrong password, so 2FA use stays hidden', function (): void {
        $community = newCommunity();
        [$user] = enrolledMember($community);
        $plain = memberWithPassword($community);
        $realm = $community->getShortCode();

        foreach ([[$user->username, TWO_FACTOR_PASSWORD], [$plain->username, 'wrong-password'], ['nobody', 'wrong-password']] as [$uid, $password]) {
            $this->post(route('realm.login', ['realm' => $realm]), ['uid' => $uid, 'password' => $password])
                ->assertRedirect()
                ->assertSessionHasErrors(['uid' => __('auth.failed')]);
        }

        $this->assertGuest();
    });

    test('a wrong code fails', function (): void {
        $community = newCommunity();
        [$user, $secret] = enrolledMember($community);
        $wrongCode = str_pad((string) ((((int) Totp::code($secret)) + 500000) % 1000000), 6, '0', STR_PAD_LEFT);

        $this->post(route('realm.login', ['realm' => $community->getShortCode()]), ['uid' => $user->username, 'password' => TWO_FACTOR_PASSWORD, 'code' => $wrongCode])
            ->assertSessionHasErrors(['uid' => __('auth.two_factor_failed')]);

        $this->assertGuest();
    });

    test('a wrong password fails even with the right code', function (): void {
        $community = newCommunity();
        [$user, $secret] = enrolledMember($community);

        $this->post(route('realm.login', ['realm' => $community->getShortCode()]), ['uid' => $user->username, 'password' => 'wrong-password', 'code' => Totp::code($secret)])
            ->assertSessionHasErrors('uid');

        $this->assertGuest();
    });

    test('the id_token reports both factors in amr', function (): void {
        $community = newCommunity();
        [$user, $secret] = enrolledMember($community);
        $realm = $community->getShortCode();

        $this->post(route('realm.login', ['realm' => $realm]), ['uid' => $user->username, 'password' => TWO_FACTOR_PASSWORD, 'code' => Totp::code($secret)]);

        $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('Amr Client', ['https://example.test/callback']);
        $client->forceFill(['community_uid' => $realm, 'requires_consent' => false])->save();

        $authorize = $this->get(route('realm.passport.authorizations.authorize', [
            'realm' => $realm,
            'client_id' => $client->id,
            'redirect_uri' => 'https://example.test/callback',
            'response_type' => 'code',
            'scope' => 'openid',
        ]));
        parse_str(parse_url((string) $authorize->headers->get('Location'), PHP_URL_QUERY), $query);

        $token = $this->post(route('realm.passport.token', ['realm' => $realm]), [
            'grant_type' => 'authorization_code',
            'client_id' => $client->id,
            'client_secret' => $client->plainSecret,
            'redirect_uri' => 'https://example.test/callback',
            'code' => $query['code'],
        ]);

        [, $payload] = explode('.', (string) $token->json('id_token'));
        $claims = json_decode(base64_decode(strtr($payload, '-_', '+/')), true);

        expect($claims['amr'])->toBe(['pwd', 'otp']);
    });

    test('the code is marked optional unless everyone needs one', function (TwoFactorMode $mode, bool $optional): void {
        $community = newCommunity();
        setTwoFactorMode($community, $mode);

        $response = $this->get(route('realm.login', ['realm' => $community->getShortCode()]))->assertOk();

        $optional ? $response->assertSeeText(__('common.optional')) : $response->assertDontSeeText(__('common.optional'));
    })->with([
        'optional' => [TwoFactorMode::Optional, true],
        'required for staff' => [TwoFactorMode::RequiredForStaff, true],
        'required' => [TwoFactorMode::Required, false],
    ]);
});

describe('enforcement', function (): void {
    test('a required realm sends accounts without a token to the setup page', function (): void {
        $community = newCommunity();
        setTwoFactorMode($community, TwoFactorMode::Required);
        $user = actingAsMember($community);
        $realm = $community->getShortCode();
        $setupUrl = route('two-factor.setup', ['realm' => $realm]);

        $this->get(route('realms.dashboard', ['realm' => $realm]))->assertRedirect($setupUrl);
        $this->get($setupUrl)->assertOk();
        expect(session('url.intended'))->toBe(route('realms.dashboard', ['realm' => $realm]));
    });

    test('optional realms, enrolled accounts and identity provider logins are not interrupted', function (TwoFactorMode $mode, bool $enrolled, bool $viaIdentityProvider): void {
        $community = newCommunity();
        setTwoFactorMode($community, $mode);
        $user = actingAsMember($community);

        if ($enrolled) {
            $user->ldap()->enableTotp(Totp::generateSecret());
        }

        if ($viaIdentityProvider) {
            TwoFactorEnforcement::markIdentityProviderLogin(session()->driver());
        }

        $this->get(route('realms.dashboard', ['realm' => $community->getShortCode()]))->assertOk();
    })->with([
        'optional' => [TwoFactorMode::Optional, false, false],
        'enrolled' => [TwoFactorMode::Required, true, false],
        'identity provider' => [TwoFactorMode::Required, false, true],
    ]);
});

describe('required for staff', function (): void {
    test('admins and moderators are sent to the setup page, plain members are not', function (string $role, bool $sent): void {
        $community = newCommunity();
        setTwoFactorMode($community, TwoFactorMode::RequiredForStaff);
        $user = match ($role) {
            'admin' => TestLdap::admin($community),
            'moderator' => TestLdap::moderator($community),
            default => TestLdap::member($community),
        };
        $this->actingAs($user);

        $response = $this->get(route('realms.dashboard', ['realm' => $community->getShortCode()]));

        $sent
            ? $response->assertRedirect(route('two-factor.setup', ['realm' => $community->getShortCode()]))
            : $response->assertOk();
    })->with([
        'admin' => ['admin', true],
        'moderator' => ['moderator', true],
        'member' => ['member', false],
    ]);

    test('the setup page tells staff why they have to set it up', function (TwoFactorMode $mode, string $notice): void {
        $community = newCommunity();
        setTwoFactorMode($community, $mode);
        $admin = TestLdap::admin($community);
        $this->actingAs($admin);

        Livewire::test(SetUpTwoFactor::class, ['realm' => $community])
            ->assertSee(__($notice))
            ->assertSee(__('profile.two_factor.app_hint'))
            ->assertSee('org.fedorahosted.freeotp', false);
    })->with([
        'staff' => [TwoFactorMode::RequiredForStaff, 'profile.two_factor.required_notice_staff'],
        'everyone' => [TwoFactorMode::Required, 'profile.two_factor.required_notice'],
    ]);

    test('moderators of a committee, nested ones too, are sent to the setup page', function (): void {
        $community = newCommunity();
        setTwoFactorMode($community, TwoFactorMode::RequiredForStaff);
        $parent = TestLdap::makeCommittee($community, 'fsr');
        $child = TestLdap::makeCommittee($community, 'ag', parentDn: $parent->getDn());
        $user = TestLdap::committeeModerator($child, $community);
        $this->actingAs($user);

        $this->get(route('realms.dashboard', ['realm' => $community->getShortCode()]))
            ->assertRedirect(route('two-factor.setup', ['realm' => $community->getShortCode()]));
    });

    test('an admin cannot remove their token, a plain member can', function (): void {
        $community = newCommunity();
        setTwoFactorMode($community, TwoFactorMode::RequiredForStaff);
        [$member, $memberSecret] = enrolledMember($community);
        [$admin, $adminSecret] = enrolledMember($community);
        TestLdap::attach($community->adminsGroup(), $admin->ldap());

        $this->actingAs($admin);
        Livewire::test(TwoFactor::class, ['realm' => $community, 'username' => $admin->username])
            ->assertViewHas('mandatory', true)
            ->set('password', TWO_FACTOR_PASSWORD)
            ->set('code', Totp::code($adminSecret))
            ->call('disable')
            ->assertForbidden();

        $this->actingAs($member);
        Livewire::test(TwoFactor::class, ['realm' => $community, 'username' => $member->username])
            ->set('password', TWO_FACTOR_PASSWORD)
            ->set('code', Totp::code($memberSecret))
            ->call('disable')
            ->assertHasNoErrors();

        expect($member->ldap()->hasTotp())->toBeFalse()
            ->and($admin->ldap()->hasTotp())->toBeTrue();
    });
});

describe('profile page', function (): void {
    test('a person sets up a token with code and password', function (): void {
        Notification::fake();
        $community = newCommunity();
        setTwoFactorMode($community, TwoFactorMode::Optional);
        $user = memberWithPassword($community);
        $this->actingAs($user);
        $realm = $community->getShortCode();

        $component = Livewire::test(TwoFactor::class, ['realm' => $community, 'username' => $user->username])
            ->call('startEnrollment');

        $secret = Crypt::decryptString(session('two_factor_pending_secret.'.$realm.'.'.$user->username));

        $component->set('password', TWO_FACTOR_PASSWORD)
            ->set('code', '000000')
            ->call('confirmEnrollment')
            ->assertHasErrors('code');

        $component->set('password', 'wrong-password')
            ->set('code', Totp::code($secret))
            ->call('confirmEnrollment')
            ->assertHasErrors('password');

        expect($user->ldap()->hasTotp())->toBeFalse();

        $component->set('password', TWO_FACTOR_PASSWORD)
            ->set('code', Totp::code($secret))
            ->call('confirmEnrollment')
            ->assertHasNoErrors();

        expect($user->ldap()->hasTotp())->toBeTrue()
            ->and($user->ldap()->checkPassword(TWO_FACTOR_PASSWORD.Totp::code($secret, time() + Totp::PERIOD)))->toBeTrue()
            ->and(ActivityLog::where('action', 'profile.two_factor_enabled')->exists())->toBeTrue();

        Notification::assertSentOnDemand(TwoFactorChanged::class, fn (TwoFactorChanged $notification, array $channels, object $notifiable): bool => $notification->change === 'enabled'
            && $notifiable->routes['mail'] === $user->ldap()->getFirstAttribute('mail'));
    });

    test('a realm without a setting offers setup, but not a second token', function (): void {
        $community = newCommunity();
        $user = actingAsMember($community);

        expect(RealmSecuritySetting::twoFactorModeFor($community->getShortCode()))->toBe(TwoFactorMode::Optional);
        Livewire::test(TwoFactor::class, ['realm' => $community, 'username' => $user->username])
            ->call('startEnrollment')
            ->assertOk();

        [$enrolled] = enrolledMember($community);
        $this->actingAs($enrolled);
        Livewire::test(TwoFactor::class, ['realm' => $community, 'username' => $enrolled->username])
            ->call('startEnrollment')
            ->assertStatus(409);
    });

    test('a person removes their token with password and code, unless it is required', function (): void {
        $community = newCommunity();
        setTwoFactorMode($community, TwoFactorMode::Required);
        [$user, $secret] = enrolledMember($community);
        $this->actingAs($user);

        Livewire::test(TwoFactor::class, ['realm' => $community, 'username' => $user->username])
            ->set('password', TWO_FACTOR_PASSWORD)
            ->set('code', Totp::code($secret))
            ->call('disable')
            ->assertForbidden();

        setTwoFactorMode($community, TwoFactorMode::Optional);

        Livewire::test(TwoFactor::class, ['realm' => $community, 'username' => $user->username])
            ->set('password', TWO_FACTOR_PASSWORD)
            ->set('code', Totp::code($secret))
            ->call('disable')
            ->assertHasNoErrors();

        expect($user->ldap()->hasTotp())->toBeFalse();
    });

    test('a realm admin resets the token of a member, the member cannot reset their own', function (): void {
        Notification::fake();
        $community = newCommunity();
        setTwoFactorMode($community, TwoFactorMode::Required);
        [$member] = enrolledMember($community);

        $this->actingAs($member);
        Livewire::test(TwoFactor::class, ['realm' => $community, 'username' => $member->username])
            ->call('resetForPerson')
            ->assertForbidden();

        $admin = TestLdap::admin($community);
        $admin->ldap()->enableTotp(Totp::generateSecret());
        $this->actingAs($admin);

        Livewire::test(TwoFactor::class, ['realm' => $community, 'username' => $member->username])
            ->call('resetForPerson')
            ->assertHasNoErrors();

        expect($member->ldap()->hasTotp())->toBeFalse()
            ->and(ActivityLog::where('action', 'profile.two_factor_reset')->exists())->toBeTrue();

        Notification::assertSentOnDemand(TwoFactorChanged::class, fn (TwoFactorChanged $notification): bool => $notification->change === 'reset');
    });
});

describe('profile page edge cases', function (): void {
    test('cancelling the setup forgets the pending secret', function (): void {
        $community = newCommunity();
        setTwoFactorMode($community, TwoFactorMode::Optional);
        $user = memberWithPassword($community);
        $this->actingAs($user);
        $key = 'two_factor_pending_secret.'.$community->getShortCode().'.'.$user->username;

        Livewire::test(TwoFactor::class, ['realm' => $community, 'username' => $user->username])
            ->call('startEnrollment')
            ->assertDispatched('modal-show', name: 'set-up-two-factor')
            ->set('password', 'typed')
            ->call('cancelEnrollment')
            ->assertSet('password', '');

        expect(session()->has($key))->toBeFalse();
    });

    test('the setup asks for password and code only in its second step', function (): void {
        $community = newCommunity();
        setTwoFactorMode($community, TwoFactorMode::Optional);
        $user = memberWithPassword($community);
        $this->actingAs($user);

        Livewire::test(TwoFactor::class, ['realm' => $community, 'username' => $user->username])
            ->call('startEnrollment')
            ->assertSee(__('profile.two_factor.scan_instructions'))
            ->assertDontSee(__('profile.two_factor.current_password'))
            ->set('enrollmentStep', 2)
            ->assertSee(__('profile.two_factor.current_password'))
            ->assertDontSee(__('profile.two_factor.scan_instructions'))
            ->call('cancelEnrollment')
            ->call('startEnrollment')
            ->assertSet('enrollmentStep', 1);
    });

    test('disabling needs the current code', function (): void {
        $community = newCommunity();
        setTwoFactorMode($community, TwoFactorMode::Optional);
        [$user] = enrolledMember($community);
        $this->actingAs($user);

        Livewire::test(TwoFactor::class, ['realm' => $community, 'username' => $user->username])
            ->set('password', TWO_FACTOR_PASSWORD)
            ->set('code', '000000')
            ->call('disable')
            ->assertHasErrors('code');

        expect($user->ldap()->hasTotp())->toBeTrue();
    });

    test('after five failed setup attempts even the right code is refused for a while', function (): void {
        $community = newCommunity();
        setTwoFactorMode($community, TwoFactorMode::Optional);
        $user = memberWithPassword($community);
        $this->actingAs($user);

        $component = Livewire::test(TwoFactor::class, ['realm' => $community, 'username' => $user->username])
            ->call('startEnrollment');
        $secret = Crypt::decryptString(session('two_factor_pending_secret.'.$community->getShortCode().'.'.$user->username));

        foreach (range(1, 5) as $attempt) {
            $component->set('password', 'wrong-password')->set('code', Totp::code($secret))->call('confirmEnrollment');
        }

        $component->set('password', TWO_FACTOR_PASSWORD)
            ->set('code', Totp::code($secret))
            ->call('confirmEnrollment')
            ->assertHasErrors('code');

        expect($user->ldap()->hasTotp())->toBeFalse();
    });

    test('after five failed attempts to disable even the right code is refused for a while', function (): void {
        $community = newCommunity();
        setTwoFactorMode($community, TwoFactorMode::Optional);
        [$user, $secret] = enrolledMember($community);
        $this->actingAs($user);

        $component = Livewire::test(TwoFactor::class, ['realm' => $community, 'username' => $user->username]);
        foreach (range(1, 5) as $attempt) {
            $component->set('password', TWO_FACTOR_PASSWORD)->set('code', '000000')->call('disable');
        }

        $component->set('password', TWO_FACTOR_PASSWORD)
            ->set('code', Totp::code($secret))
            ->call('disable')
            ->assertHasErrors('code');

        expect($user->ldap()->hasTotp())->toBeTrue();
    });

    test('resetting an account without address or database row needs no mail and no logout', function (): void {
        Notification::fake();
        $community = newCommunity();
        $ldap = TestLdap::makeUser(community: $community);
        $ldap->setAttribute('mail', []);
        $ldap->save();
        $ldap->enableTotp(Totp::generateSecret());
        actingAsAdmin($community);

        Livewire::test(TwoFactor::class, ['realm' => $community, 'username' => $ldap->getFirstAttribute('uid')])
            ->call('resetForPerson')
            ->assertHasNoErrors();

        expect($ldap->fresh()->hasTotp())->toBeFalse();
        Notification::assertNothingSent();
    });
});

test('only admins see in the member list who has set it up', function (): void {
    $community = newCommunity();
    setTwoFactorMode($community, TwoFactorMode::Optional);
    enrolledMember($community);
    actingAsAdmin($community);

    Livewire::test(ListMembers::class, ['realm' => $community])
        ->set('layout', 'table')
        ->call('loadMembers')
        ->assertSee(__('realms.two_factor_column'))
        ->assertSee(__('profile.two_factor.status_enabled'));

    actingAsModerator($community);

    Livewire::test(ListMembers::class, ['realm' => $community])
        ->set('layout', 'table')
        ->call('loadMembers')
        ->assertDontSee(__('realms.two_factor_column'));
});

test('a realm admin sets the two-factor mode', function (): void {
    $community = newCommunity();
    actingAsAdmin($community);

    Livewire::test(EditRealm::class, ['realm' => $community])
        ->set('two_factor_mode', 'required')
        ->call('save')
        ->assertHasNoErrors();

    expect(RealmSecuritySetting::twoFactorModeFor($community->getShortCode()))->toBe(TwoFactorMode::Required);

    Livewire::test(EditRealm::class, ['realm' => $community])
        ->set('two_factor_mode', 'nonsense')
        ->call('save')
        ->assertHasErrors('two_factor_mode');
});

test('setting up a token ends the person\'s other sessions', function (): void {
    Notification::fake();
    $community = newCommunity();
    setTwoFactorMode($community, TwoFactorMode::Optional);
    $user = memberWithPassword($community);
    $this->actingAs($user);
    writeTestSession('other-device-session', ['_token' => 'x']);
    DB::table('sessions')->where('id', 'other-device-session')->update(['user_id' => $user->id]);
    $realm = $community->getShortCode();

    $component = Livewire::test(TwoFactor::class, ['realm' => $community, 'username' => $user->username])->call('startEnrollment');
    $secret = Crypt::decryptString(session('two_factor_pending_secret.'.$realm.'.'.$user->username));
    $component->set('password', TWO_FACTOR_PASSWORD)->set('code', Totp::code($secret))->call('confirmEnrollment')->assertHasNoErrors();

    expect(DB::table('sessions')->where('id', 'other-device-session')->exists())->toBeFalse();
});

test('the migration turns a realm that had it off into optional', function (): void {
    Realm::ensure('legacy-off');
    DB::table('realm_security_settings')->insert(['realm' => 'legacy-off', 'two_factor_mode' => 'off']);

    (require database_path('migrations/2026_12_06_000001_drop_two_factor_mode_off.php'))->up();

    expect(RealmSecuritySetting::twoFactorModeFor('legacy-off'))->toBe(TwoFactorMode::Optional);
});

describe('setup page', function (): void {
    test('a person who has to set it up activates it there and continues where they were sent from', function (): void {
        Notification::fake();
        $community = newCommunity();
        setTwoFactorMode($community, TwoFactorMode::Required);
        $user = memberWithPassword($community);
        $this->actingAs($user);
        $realm = $community->getShortCode();
        session()->put('url.intended', route('realms.members', ['realm' => $realm]));

        $component = Livewire::test(SetUpTwoFactor::class, ['realm' => $community])
            ->assertViewHas('qrCode', fn (?string $qrCode): bool => $qrCode !== null);
        $secret = Crypt::decryptString(session('two_factor_pending_secret.'.$realm.'.'.$user->username));

        $component->set('password', TWO_FACTOR_PASSWORD)
            ->set('code', Totp::code($secret))
            ->call('confirmEnrollment')
            ->assertHasNoErrors()
            ->assertRedirect(route('realms.members', ['realm' => $realm]));

        expect($user->ldap()->hasTotp())->toBeTrue();
    });

    test('the secret survives a reload', function (): void {
        $community = newCommunity();
        setTwoFactorMode($community, TwoFactorMode::Required);
        $user = actingAsMember($community);
        $key = 'two_factor_pending_secret.'.$community->getShortCode().'.'.$user->username;

        Livewire::test(SetUpTwoFactor::class, ['realm' => $community]);
        $first = Crypt::decryptString(session($key));
        Livewire::test(SetUpTwoFactor::class, ['realm' => $community]);

        expect(Crypt::decryptString(session($key)))->toBe($first);
    });

    test('someone who does not have to set it up is sent on', function (): void {
        $community = newCommunity();
        setTwoFactorMode($community, TwoFactorMode::Optional);
        actingAsMember($community);

        Livewire::test(SetUpTwoFactor::class, ['realm' => $community])
            ->assertRedirect(RouteServiceProvider::home($community->getShortCode()));
    });
});
