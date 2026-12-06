<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\Support\TestLdap;

uses(RefreshDatabase::class);

test('the old delegated-user API now lives under /api-legacy, not /api', function (): void {
    $community = newCommunity();
    $user = TestLdap::member($community);

    Passport::actingAs($user, ['committees']);

    $this->getJson('/api/user')->assertNotFound();
    $this->getJson('/api-legacy/user')->assertOk();
    $this->getJson('/api-legacy/my/committees')->assertOk();
});

describe('my/groups', function (): void {
    beforeEach(function (): void {
        $this->community = newCommunity();
        $this->other = newCommunity();
        $this->user = TestLdap::member($this->community);
        $ldapUser = $this->user->ldap();

        $this->direct = TestLdap::makeGroup($this->community, 'direct');
        TestLdap::attach($this->direct, $ldapUser);

        $role = TestLdap::makeRole(TestLdap::makeCommittee($this->community, 'stura'), 'mitglied');
        $role->addAttribute('uniqueMember', $ldapUser->getDn());
        $this->viaRole = TestLdap::makeGroup($this->community, 'viarole');
        $this->viaRole->addAttribute('uniqueMember', $role->getDn());

        $this->elsewhere = TestLdap::makeGroup($this->other, 'elsewhere');
        TestLdap::attach($this->elsewhere, $ldapUser);

        TestLdap::makeGroup($this->community, 'unrelated');

        Passport::actingAs($this->user, ['groups']);
    });

    test('lists the groups the user belongs to directly or through a role', function (): void {
        $groups = array_values($this->getJson('/api-legacy/my/groups')->assertOk()->json());

        expect($groups)->toEqualCanonicalizing([$this->direct->getDn(), $this->viaRole->getDn(), $this->elsewhere->getDn()]);
    });

    test('can be limited to one community', function (): void {
        $groups = array_values($this->getJson('/api-legacy/my/groups/'.$this->community->getShortCode())->assertOk()->json());

        expect($groups)->toEqualCanonicalizing([$this->direct->getDn(), $this->viaRole->getDn()]);
    });

    test('requires the groups scope', function (): void {
        Passport::actingAs($this->user, ['committees']);

        $this->getJson('/api-legacy/my/groups')->assertForbidden();
    });
});

test('my/committees can be limited to one community, not one whose name merely starts the same', function (): void {
    $uid = 'lc'.bin2hex(random_bytes(3));
    $community = newCommunity($uid);
    $lookalike = newCommunity($uid.'x');
    $user = TestLdap::member($community);
    $ldapUser = $user->ldap();
    foreach ([[$community, 'fsr', 'Fachschaftsrat'], [$lookalike, 'other', 'Anderes']] as [$realm, $ou, $name]) {
        $committee = TestLdap::makeCommittee($realm, $ou);
        $committee->setFirstAttribute('description', $name)->save();
        TestLdap::makeRole($committee, 'mitglied')->addAttribute('uniqueMember', $ldapUser->getDn());
    }
    Passport::actingAs($user, ['committees']);

    $this->getJson("/api-legacy/my/committees/$uid")->assertOk()->assertExactJson(['fsr' => 'Fachschaftsrat']);
});
