<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('an unverified user is sent to the verification notice of the realm', function (): void {
    $community = newCommunity();
    $user = actingAsMember($community);
    $user->forceFill(['email_verified_at' => null])->save();

    $this->get(route('realms.dashboard', $community))
        ->assertRedirect(route('verification.notice', $community));
});

test('an unverified API-style request gets a 403 instead of a redirect', function (): void {
    $community = newCommunity();
    $user = actingAsMember($community);
    $user->forceFill(['email_verified_at' => null])->save();

    $this->getJson(route('realms.dashboard', $community))->assertForbidden();
});
