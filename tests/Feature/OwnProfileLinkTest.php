<?php

use App\Ldap\Community;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TestLdap;

uses(RefreshDatabase::class);

test('a superadmin in another realm gets no profile link in sidebar or dashboard', function (): void {
    $community = newCommunity();
    $superAdmin = TestLdap::superAdmin();

    $ownProfile = route('profile', ['realm' => Community::ADMIN_REALM_UID, 'username' => $superAdmin->username]);
    $foreignProfile = route('profile', ['realm' => $community->getShortCode(), 'username' => $superAdmin->username]);

    $this->actingAs($superAdmin)
        ->get(route('realms.dashboard', ['realm' => $community->getShortCode()]))
        ->assertOk()
        ->assertDontSee($foreignProfile, false)
        ->assertDontSee(__('realms.dashboard.profile_explanation', ['name' => $community->getFirstAttribute('description')]))
        // only the header's user menu links the own profile
        ->assertSee('href="'.$ownProfile.'"', false);
});

test('a superadmin in the admin realm gets the profile link in sidebar and dashboard', function (): void {
    $superAdmin = TestLdap::superAdmin();
    $ownProfile = route('profile', ['realm' => Community::ADMIN_REALM_UID, 'username' => $superAdmin->username]);

    $html = $this->actingAs($superAdmin)
        ->get(route('realms.dashboard', ['realm' => Community::ADMIN_REALM_UID]))
        ->assertOk()
        ->getContent();

    // header, sidebar and dashboard tile
    expect(substr_count($html, 'href="'.$ownProfile.'"'))->toBe(3);
});

test('a member gets profile links to their own realm', function (): void {
    $community = newCommunity();
    $member = TestLdap::member($community);
    $ownProfile = route('profile', ['realm' => $community->getShortCode(), 'username' => $member->username]);

    $html = $this->actingAs($member)
        ->get(route('realms.dashboard', ['realm' => $community->getShortCode()]))
        ->assertOk()
        ->getContent();

    expect(substr_count($html, 'href="'.$ownProfile.'"'))->toBe(3);
});
