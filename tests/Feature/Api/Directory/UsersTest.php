<?php

use App\Models\ProfilePicture;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\TestLdap;

uses(RefreshDatabase::class);

test('a registered client can look up a member of its community', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $target = TestLdap::member($community);
    $ldapTarget = TestLdap::findByUsername($target->username);

    actingAsDirectoryClient($community, ['users']);

    $response = $this->getJson("/api/$uid/users/{$target->username}");

    $response->assertOk()->assertJson([
        'uid' => $target->username,
        'name' => $ldapTarget->getFirstAttribute('cn'),
        'given_name' => $ldapTarget->getFirstAttribute('givenName'),
        'family_name' => $ldapTarget->getFirstAttribute('sn'),
        'picture' => null,
    ]);
});

test('the response includes the user\'s course of study (Studiengang)', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $target = TestLdap::member($community);
    TestLdap::findByUsername($target->username)->fill(['description' => 'Informatik'])->save();

    actingAsDirectoryClient($community, ['users']);

    $response = $this->getJson("/api/$uid/users/{$target->username}");

    $response->assertOk()->assertJson(['course' => 'Informatik']);
});

test('a user with a profile picture gets its URL in the response', function (): void {
    Storage::fake('public');

    $community = newCommunity();
    $uid = $community->getShortCode();
    $target = TestLdap::member($community);

    Storage::disk('public')->put('avatars/some-file-id.webp', 'fake-image-contents');
    ProfilePicture::create([
        'user' => $target->username,
        'realm' => $uid,
        'file_id' => 'some-file-id',
    ]);

    actingAsDirectoryClient($community, ['users']);

    $response = $this->getJson("/api/$uid/users/{$target->username}");

    $response->assertOk()->assertJson([
        'picture' => asset('storage/avatars/some-file-id.webp'),
    ]);
});

test('the profile picture of the same username in another realm is not returned', function (): void {
    $community = newCommunity();
    $target = TestLdap::member($community);
    ProfilePicture::create(['user' => $target->username, 'realm' => newCommunity()->getShortCode(), 'file_id' => 'other-realm']);

    actingAsDirectoryClient($community, ['users']);

    $this->getJson("/api/{$community->getShortCode()}/users/{$target->username}")
        ->assertOk()
        ->assertJson(['picture' => null]);
});

test('looking up a user requires its own users scope - committees and groups no longer suffice', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $target = TestLdap::member($community);

    actingAsDirectoryClient($community, ['committees', 'groups']);

    $this->getJson("/api/$uid/users/{$target->username}")->assertForbidden();
});

test('looking up a user requires authentication', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $target = TestLdap::member($community);

    $this->getJson("/api/$uid/users/{$target->username}")->assertUnauthorized();
});

test('a client registered for a different community cannot look up this community\'s users', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $otherCommunity = newCommunity();
    $target = TestLdap::member($community);

    actingAsDirectoryClient($otherCommunity, ['users']);

    $this->getJson("/api/$uid/users/{$target->username}")->assertForbidden();
});

test('looking up an unknown username returns 404', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();

    actingAsDirectoryClient($community, ['users']);

    $this->getJson("/api/$uid/users/does-not-exist")->assertNotFound();
});

test('looking up a real user who is not a member of this community returns 404', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $otherCommunity = newCommunity();
    $elsewhereUser = TestLdap::member($otherCommunity);

    actingAsDirectoryClient($community, ['users']);

    $this->getJson("/api/$uid/users/{$elsewhereUser->username}")->assertNotFound();
});

test('with the address scope the response includes the user\'s address', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $target = TestLdap::member($community);
    TestLdap::findByUsername($target->username)->fill([
        'street' => 'Musterstraße 1',
        'postalCode' => '12345',
        'l' => 'Musterstadt',
    ])->save();

    actingAsDirectoryClient($community, ['users', 'address']);

    $this->getJson("/api/$uid/users/{$target->username}")
        ->assertOk()
        ->assertJsonPath('address', [
            'street_address' => 'Musterstraße 1',
            'postal_code' => '12345',
            'locality' => 'Musterstadt',
        ]);
});

test('with the address scope a user without address gets address null', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $target = TestLdap::member($community);

    actingAsDirectoryClient($community, ['users', 'address']);

    $response = $this->getJson("/api/$uid/users/{$target->username}")->assertOk();

    expect($response->json())->toHaveKey('address')
        ->and($response->json('address'))->toBeNull();
});

test('without the address scope the response has no address', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $target = TestLdap::member($community);
    TestLdap::findByUsername($target->username)->fill(['street' => 'Musterstraße 1'])->save();

    actingAsDirectoryClient($community, ['users']);

    $response = $this->getJson("/api/$uid/users/{$target->username}")->assertOk();

    expect($response->json())->not->toHaveKey('address');
});

test('the address scope alone does not grant access to users', function (): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $target = TestLdap::member($community);

    actingAsDirectoryClient($community, ['address']);

    $this->getJson("/api/$uid/users/{$target->username}")->assertForbidden();
});
