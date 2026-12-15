<?php

use App\Ldap\Community;
use App\Ldap\Domain;
use App\Ldap\User as LdapUser;
use LdapRecord\Models\ModelNotFoundException;
use Tests\Support\TestLdap;

test('groups() lists the groups a person is a direct member of', function (): void {
    $community = newCommunity();
    $user = TestLdap::makeUser(community: $community);
    $group = TestLdap::makeGroup($community, 'newsletter');
    TestLdap::attach($group, $user);

    expect($user->groups()->get()->map->getDn()->all())->toContain($group->getDn());
});

test('memberOf is fetched even when only some attributes are selected', function (): void {
    $community = newCommunity();
    $user = TestLdap::makeUser(community: $community);
    TestLdap::attach(TestLdap::makeGroup($community, 'newsletter'), $user);

    $entry = LdapUser::query()->in($community->peopleDn())->select(['uid'])->where('uid', '=', $user->getFirstAttribute('uid'))->first();

    expect($entry->getAttribute('memberof'))->not->toBeEmpty()
        ->and($entry->getAttribute('mail'))->toBeEmpty();
});

test('adding an address that is already there changes nothing', function (): void {
    $user = TestLdap::makeUser(community: newCommunity());
    $user->addAdditionalEmail('alias@example.test');

    $user->addAdditionalEmail('alias@example.test');

    expect($user->additionalEmails())->toBe(['alias@example.test']);
});

test('an empty password never binds', function (): void {
    expect(TestLdap::makeUser(community: newCommunity())->checkPassword(''))->toBeFalse();
});

test('LDAP entries do not support scoped child route bindings', function (): void {
    (new Community)->resolveChildRouteBinding('committee', 'fsr', null);
})->throws(LogicException::class);

test('a domain without its community fails loudly', function (): void {
    $domain = new Domain;
    $domain->setDn('dc=example,ou=Domains,ou=nowhere,ou=Communities,'.config('ldap.connections.default.base_dn'));

    $domain->community();
})->throws(ModelNotFoundException::class);

test('the last login is the later of the LDAP bind and the StuMV login', function (): void {
    $user = new LdapUser;
    $app = now()->subDay();

    expect($user->lastLogin(null))->toBeNull()
        ->and($user->lastLogin($app)?->timestamp)->toBe($app->timestamp);

    $user->setRawAttributes(['pwdlastsuccess' => [now()->subWeek()->utc()->format('YmdHis\\Z')]]);
    expect($user->lastLogin($app)?->timestamp)->toBe($app->timestamp);

    $user->setRawAttributes(['pwdlastsuccess' => [now()->utc()->format('YmdHis\\Z')]]);
    expect($user->lastLogin($app)?->greaterThan($app))->toBeTrue();
});
