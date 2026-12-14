<?php

use App\Enums\TwoFactorMode;
use App\Ldap\Community;
use App\Ldap\User as LdapUser;
use App\Livewire\Auth\AcceptTerms;
use App\Livewire\Settings\EditRealmTerms;
use App\Models\ActivityLog;
use App\Models\RealmSecuritySetting;
use App\Models\RealmTerms;
use App\Models\RealmTermsVersion;
use App\Models\TermsAcceptance;
use App\Support\Accounts\AccountPurger;
use App\Support\TermsOfUse;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Tests\Support\TestLdap;

function publishTerms(Community|string $realm, string $content = '<p>Sei nett.</p>', bool $enabled = true): RealmTermsVersion
{
    $uid = $realm instanceof Community ? $realm->getShortCode() : $realm;
    RealmTerms::updateOrCreate(['realm' => $uid], ['enabled' => $enabled]);

    return RealmTermsVersion::create(['realm' => $uid, 'content' => $content]);
}

describe('settings', function (): void {
    test('an admin publishes terms, corrects them in place and publishes a new version', function (): void {
        $community = newCommunity();
        $uid = $community->getShortCode();
        actingAsAdmin($community);

        $component = Livewire::test(EditRealmTerms::class, ['realm' => $community])
            ->set('enabled', true)
            ->set('content', '<p>Erste Fassung</p><script>alert(1)</script>')
            ->call('save')
            ->assertHasNoErrors();

        expect(RealmTerms::forRealm($uid)->enabled)->toBeTrue()
            ->and(RealmTermsVersion::where('realm', $uid)->sole()->content)->toBe('<p>Erste Fassung</p>');

        $component->set('new_version', false)->set('content', '<p>Erste Fassung, korrigiert</p>')->call('save');
        expect(RealmTermsVersion::where('realm', $uid)->sole()->content)->toBe('<p>Erste Fassung, korrigiert</p>');

        $component->set('new_version', true)->set('content', '<h2>Zweite Fassung</h2>')->call('save');
        expect(RealmTermsVersion::where('realm', $uid)->count())->toBe(2)
            ->and(RealmTermsVersion::latestFor($uid)->content)->toBe('<h2>Zweite Fassung</h2>')
            ->and(ActivityLog::where('action', 'realm_terms_version.created')->count())->toBe(2)
            ->and(ActivityLog::where('action', 'realm_terms_version.updated')->count())->toBe(1);
    });

    test('the settings show how many members accepted the current version', function (): void {
        $community = newCommunity();
        $version = publishTerms($community);
        $admin = actingAsAdmin($community);
        TestLdap::member($community);
        TermsOfUse::accept($version, $admin->username);

        Livewire::test(EditRealmTerms::class, ['realm' => $community])
            ->assertViewHas('acceptances', 1)
            ->assertViewHas('members', 2);
    });

    test('a pasted h1 becomes an h2, the pages have their own h1', function (): void {
        $community = newCommunity();
        actingAsAdmin($community);

        Livewire::test(EditRealmTerms::class, ['realm' => $community])
            ->set('enabled', true)
            ->set('content', '<h1 class="x">Titel</h1><h3>Abschnitt</h3>')
            ->call('save');

        expect(RealmTermsVersion::latestFor($community->getShortCode())->content)->toBe('<h2>Titel</h2><h3>Abschnitt</h3>');
        $this->get(route('realm.terms', ['realm' => $community->getShortCode()]))
            ->assertSeeHtml('<h1');
    });

    test('empty terms are not published', function (): void {
        $community = newCommunity();
        actingAsAdmin($community);

        Livewire::test(EditRealmTerms::class, ['realm' => $community])
            ->set('content', '<p> </p>')
            ->call('save')
            ->assertHasErrors('content');

        expect(RealmTermsVersion::count())->toBe(0);
    });

    test('a plain member cannot open the settings', function (): void {
        $community = newCommunity();
        actingAsMember($community);

        Livewire::test(EditRealmTerms::class, ['realm' => $community])->assertForbidden();
    });
});

describe('login', function (): void {
    test('someone who has not accepted is sent to the terms first and continues afterwards', function (): void {
        $community = newCommunity();
        $realm = $community->getShortCode();
        $version = publishTerms($community);
        $user = actingAsMember($community);

        $this->get(route('realms.dashboard', ['realm' => $realm]))
            ->assertRedirect(route('terms.accept', ['realm' => $realm]));

        Livewire::test(AcceptTerms::class, ['realm' => $community])
            ->assertSee('Sei nett.')
            ->assertSee(__('terms.required_notice'))
            ->call('accept')
            ->assertHasErrors('accepted')
            ->set('accepted', true)
            ->call('accept')
            ->assertHasNoErrors()
            ->assertRedirect(route('realms.dashboard', ['realm' => $realm]));

        expect(TermsOfUse::hasAccepted($version, $user->username))->toBeTrue();
        $this->get(route('realms.dashboard', ['realm' => $realm]))->assertOk();
    });

    test('a new version applies from the next login on, not in the running session', function (): void {
        $community = newCommunity();
        $realm = $community->getShortCode();
        $first = publishTerms($community);
        $user = actingAsMember($community);
        TermsOfUse::accept($first, $user->username);

        $this->get(route('realms.dashboard', ['realm' => $realm]))->assertOk();
        publishTerms($community, '<p>Neue Fassung</p>');
        $this->get(route('realms.dashboard', ['realm' => $realm]))->assertOk();

        $this->flushSession();
        $this->get(route('realms.dashboard', ['realm' => $realm]))
            ->assertRedirect(route('terms.accept', ['realm' => $realm]));

        Livewire::test(AcceptTerms::class, ['realm' => $community])
            ->assertSee('Neue Fassung')
            ->assertSee(__('terms.updated_notice'));
    });

    test('the terms come before a required two-factor setup', function (): void {
        $community = newCommunity();
        $realm = $community->getShortCode();
        RealmSecuritySetting::create(['realm' => $realm, 'two_factor_mode' => TwoFactorMode::Required]);
        $version = publishTerms($community);
        $user = actingAsMember($community);

        $this->get(route('realms.dashboard', ['realm' => $realm]))
            ->assertRedirect(route('terms.accept', ['realm' => $realm]));
        $this->get(route('terms.accept', ['realm' => $realm]))->assertOk();

        TermsOfUse::accept($version, $user->username);
        $this->get(route('realms.dashboard', ['realm' => $realm]))
            ->assertRedirect(route('two-factor.setup', ['realm' => $realm]));
    });

    test('switched off terms are not asked for', function (): void {
        $community = newCommunity();
        publishTerms($community, enabled: false);
        actingAsMember($community);

        $this->get(route('realms.dashboard', ['realm' => $community->getShortCode()]))->assertOk();
    });
});

describe('registration', function (): void {
    beforeEach(function (): void {
        $this->username = 'phpterms'.bin2hex(random_bytes(4));
        $this->password = 'Aa1!'.bin2hex(random_bytes(8));
    });

    afterEach(function (): void {
        LdapUser::findByUsername($this->username)?->delete();
    });

    test('the checkbox is required while terms are in force and the acceptance is recorded', function (): void {
        Event::fake([Registered::class]);
        $version = publishTerms('testcom');

        $component = Livewire::test('register-user', ['realm' => Community::findByUid('testcom')])
            ->assertSee(__('terms.title'))
            ->set('email', $this->username.'@example.test')
            ->set('first_name', 'Happy')
            ->set('last_name', 'Path')
            ->set('username', $this->username)
            ->set('password', $this->password)
            ->set('password_confirmation', $this->password)
            ->call('save')
            ->assertHasErrors('terms_accepted');

        expect(LdapUser::findByUsername($this->username))->toBeNull();

        $component->set('terms_accepted', true)->call('save')->assertHasNoErrors();

        expect(TermsOfUse::hasAccepted($version, $this->username))->toBeTrue();
    });

    test('terms published while the form was open have to be read again', function (): void {
        Event::fake([Registered::class]);
        publishTerms('testcom');

        $component = Livewire::test('register-user', ['realm' => Community::findByUid('testcom')]);
        publishTerms('testcom', '<p>Neu</p>');

        $component->set('email', $this->username.'@example.test')
            ->set('first_name', 'Happy')
            ->set('last_name', 'Path')
            ->set('username', $this->username)
            ->set('password', $this->password)
            ->set('password_confirmation', $this->password)
            ->set('terms_accepted', true)
            ->call('save')
            ->assertHasErrors('terms_accepted')
            ->assertSet('terms_accepted', false);
    });

    test('without terms there is no checkbox to tick', function (): void {
        Event::fake([Registered::class]);

        Livewire::test('register-user', ['realm' => Community::findByUid('testcom')])
            ->assertDontSee(__('terms.register_label'))
            ->set('email', $this->username.'@example.test')
            ->set('first_name', 'Happy')
            ->set('last_name', 'Path')
            ->set('username', $this->username)
            ->set('password', $this->password)
            ->set('password_confirmation', $this->password)
            ->call('save')
            ->assertHasNoErrors();
    });
});

describe('public page', function (): void {
    test('the terms in force are public and linked in the footer', function (): void {
        $community = newCommunity();
        $realm = $community->getShortCode();
        publishTerms($community, '<p>Öffentlich</p>');

        $this->get(route('realm.terms', ['realm' => $realm]))
            ->assertOk()
            ->assertSee('Öffentlich');
        $this->get(route('realm.login', ['realm' => $realm]))
            ->assertSee(route('realm.terms', ['realm' => $realm]));
    });

    test('the page lists the headings as contents and links to them', function (): void {
        $community = newCommunity();
        publishTerms($community, '<h2>Geltung &amp; Umfang</h2><p>a</p><h3>Details</h3><h2>Geltung &amp; Umfang</h2>');

        $this->get(route('realm.terms', ['realm' => $community->getShortCode()]))
            ->assertSeeHtml('<h2 id="geltung-umfang">')
            ->assertSeeHtml('<h2 id="geltung-umfang-2">')
            ->assertSeeHtml('href="#details"')
            ->assertSee(__('terms.contents'));
    });

    test('there is no page while the terms are switched off', function (): void {
        $community = newCommunity();
        publishTerms($community, enabled: false);

        $this->get(route('realm.terms', ['realm' => $community->getShortCode()]))->assertNotFound();
        $this->get(route('realm.login', ['realm' => $community->getShortCode()]))
            ->assertDontSee(route('realm.terms', ['realm' => $community->getShortCode()]));
    });

    test('the page stays reachable for someone who still has to accept', function (): void {
        $community = newCommunity();
        publishTerms($community);
        actingAsMember($community);

        $this->get(route('realm.terms', ['realm' => $community->getShortCode()]))->assertOk();
    });
});

test('deleting an account removes its acceptances', function (): void {
    $community = newCommunity();
    $version = publishTerms($community);
    $ldap = TestLdap::makeUser(community: $community);
    $username = $ldap->getFirstAttribute('uid');
    TermsAcceptance::create(['realm_terms_version_id' => $version->id, 'realm' => $community->getShortCode(), 'username' => $username]);

    AccountPurger::purge($community, $username);

    expect(TermsAcceptance::count())->toBe(0);
});
