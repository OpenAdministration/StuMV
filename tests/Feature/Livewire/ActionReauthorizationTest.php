<?php

use App\Livewire\Profile\Picture;
use App\Livewire\Profile\Profile;
use App\Livewire\Realm\LdapSyncStatus;
use App\Livewire\Realm\MailmanSyncStatus;
use App\Livewire\SyncLdap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\TestLdap;

uses(RefreshDatabase::class);

// Actions are separate requests: someone whose rights are gone must not act through a page opened before
test('actions re-check the rights mount() checked', function (string $component, string $action, bool $byUsername): void {
    $community = newCommunity();
    $target = TestLdap::member($community);
    actingAsAdmin($community);

    $params = $byUsername
        ? ['realm' => $community, 'username' => $target->username]
        : ['uid' => $community->getShortCode()];
    $page = Livewire::withoutLazyLoading()->test($component, $params);

    $this->actingAs(TestLdap::member($community));

    $page->call($action)->assertForbidden();
})->with([
    'profile' => [Profile::class, 'save', true],
    'picture' => [Picture::class, 'deletePicture', true],
    'ldap sync' => [SyncLdap::class, 'syncLdap', false],
    'ldap sync status' => [LdapSyncStatus::class, 'refresh', false],
    'mailman sync status' => [MailmanSyncStatus::class, 'refresh', false],
]);
