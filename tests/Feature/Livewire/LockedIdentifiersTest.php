<?php

use App\Livewire\Committee\NewCommittee;
use App\Livewire\Committee\NewCommitteeModerator;
use App\Livewire\Committee\NewRole;
use App\Livewire\Group\NewGroup;
use App\Livewire\Realm\ListActivityLogs;
use App\Livewire\Realm\NewAdmin;
use App\Livewire\Realm\NewModerator;
use App\Livewire\Realm\NewRealm;
use App\Livewire\Settings\Api\ListApiClients;
use App\Livewire\Settings\Api\NewApiClient;
use App\Livewire\Settings\IdentityProvider\NewIdentityProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Symfony\Component\Finder\Finder;

uses(RefreshDatabase::class);

test('every livewire property identifying a realm or object is locked', function (): void {
    $identifiers = [
        'realm_uid', 'uid', 'ou', 'cn', 'dn', 'community_name', 'group_cn', 'group_dn',
        'clientId', 'providerId', 'currentUsername', 'allRealms',
    ];

    // Real form inputs that happen to share an identifier's name.
    $formInputs = [
        NewRealm::class.'::uid',
        NewGroup::class.'::cn',
        NewRole::class.'::cn',
        NewCommittee::class.'::ou',
        NewAdmin::class.'::dn',
        NewModerator::class.'::dn',
        NewCommitteeModerator::class.'::dn',
    ];

    $unlocked = [];

    foreach (Finder::create()->files()->in(app_path('Livewire'))->name('*.php') as $file) {
        $class = 'App\\Livewire\\'.str_replace('/', '\\', Str::beforeLast($file->getRelativePathname(), '.php'));
        if (! class_exists($class) || ! is_subclass_of($class, Component::class)) {
            continue;
        }

        foreach (new ReflectionClass($class)->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            $name = $class.'::'.$property->getName();
            if (in_array($property->getName(), $identifiers, true)
                && $property->getAttributes(Locked::class) === []
                && ! in_array($name, $formInputs, true)) {
                $unlocked[] = $name;
            }
        }
    }

    expect($unlocked)->toBe([]);
});

test('a realm admin cannot retarget NewAdmin at another realm', function (): void {
    $own = newCommunity();
    $foreign = newCommunity();
    actingAsAdmin($own);

    Livewire::test(NewAdmin::class, ['realm' => $own])
        ->set('realm_uid', $foreign->getShortCode());
})->throws(CannotUpdateLockedPropertyException::class);

test('a realm admin cannot retarget API client management at another realm', function (string $component): void {
    $own = newCommunity();
    $foreign = newCommunity();
    actingAsAdmin($own);

    Livewire::test($component, ['realm' => $own])
        ->set('uid', $foreign->getShortCode());
})->with([NewApiClient::class, ListApiClients::class, NewIdentityProvider::class])
    ->throws(CannotUpdateLockedPropertyException::class);

test('a realm admin cannot widen the activity log to all realms', function (): void {
    $own = newCommunity();
    actingAsAdmin($own);

    Livewire::test(ListActivityLogs::class, ['realm' => $own])
        ->set('allRealms', true);
})->throws(CannotUpdateLockedPropertyException::class);
