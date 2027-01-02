<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TestLdap;

uses(RefreshDatabase::class);

test('a foreign client gets 403 whether or not the requested entry exists', function (string $path): void {
    $community = newCommunity();
    $uid = $community->getShortCode();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    TestLdap::makeRole($committee, 'mitglied');
    TestLdap::makeGroup($community, 'lecturers');
    $member = TestLdap::member($community)->username;

    actingAsDirectoryClient(newCommunity(), ['committees', 'groups', 'users']);

    $this->getJson("/api/$uid/".str_replace('{member}', $member, $path))->assertForbidden();
    $this->getJson("/api/$uid/".str_replace(['fsr', 'mitglied', 'lecturers', '{member}'], 'unknown', $path))->assertForbidden();
})->with([
    'committees/fsr',
    'committees/fsr/roles',
    'committees/fsr/roles/mitglied',
    'committees/fsr/roles/mitglied/members',
    'groups/lecturers',
    'groups/lecturers/members',
    'users/{member}',
    'users/{member}/roles',
    'users/{member}/committees',
    'users/{member}/groups',
]);
