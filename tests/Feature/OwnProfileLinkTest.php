<?php

use App\Ldap\Community;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TestLdap;

uses(RefreshDatabase::class);

test('a superadmin in another realm gets profile links to their own realm', function (): void {
    $community = newCommunity();
    $superAdmin = TestLdap::superAdmin();

    $ownProfile = route('profile', ['realm' => Community::ADMIN_REALM_UID, 'username' => $superAdmin->username]);
    $foreignProfile = route('profile', ['realm' => $community->getShortCode(), 'username' => $superAdmin->username]);

    $this->actingAs($superAdmin)
        ->get(route('realms.dashboard', ['realm' => $community->getShortCode()]))
        ->assertOk()
        ->assertSee('href="'.$ownProfile.'"', false)
        ->assertDontSee($foreignProfile, false);

    $this->get($ownProfile)->assertOk();
});

test('a member gets profile links to their own realm', function (): void {
    $community = newCommunity();
    $member = TestLdap::member($community);

    $this->actingAs($member)
        ->get(route('realms.dashboard', ['realm' => $community->getShortCode()]))
        ->assertOk()
        ->assertSee('href="'.route('profile', ['realm' => $community->getShortCode(), 'username' => $member->username]).'"', false);
});
