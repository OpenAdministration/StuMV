<?php

use App\Models\Realm;
use App\Models\RealmContact;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('a new community gets its realm row', function (): void {
    expect(Realm::find(newCommunity()->getShortCode()))->not->toBeNull();
});

test('adds the realm row of a community created outside the app', function (): void {
    $uid = newCommunity()->getShortCode();
    Realm::whereKey($uid)->delete();

    $this->artisan('app:sync-realms')->assertExitCode(0);

    expect(Realm::find($uid))->not->toBeNull();
});

test('lists realms that are gone from LDAP but keeps them without --prune', function (): void {
    Realm::ensure('tgone');

    $this->artisan('app:sync-realms')
        ->expectsOutputToContain('tgone')
        ->assertExitCode(0);

    expect(Realm::find('tgone'))->not->toBeNull();
});

test('--prune deletes the data of realms gone from LDAP', function (): void {
    $kept = newCommunity()->getShortCode();
    Realm::ensure('tgone');
    RealmContact::create(['realm' => 'tgone', 'email' => 'gone@example.test']);
    RealmContact::create(['realm' => $kept, 'email' => 'kept@example.test']);

    $this->artisan('app:sync-realms', ['--prune' => true])
        ->expectsConfirmation('Delete all data of these realms?', 'yes')
        ->assertExitCode(0);

    expect(Realm::find('tgone'))->toBeNull()
        ->and(RealmContact::forRealm('tgone'))->toBeNull()
        ->and(RealmContact::forRealm($kept))->not->toBeNull();
});
