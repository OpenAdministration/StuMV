<?php

use Diglactic\Breadcrumbs\Breadcrumbs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Tests\Support\TestLdap;

uses(RefreshDatabase::class);

test('route() takes a community directly', function (): void {
    $community = newCommunity();

    expect(route('realms.dashboard', $community))
        ->toBe(url($community->getShortCode().'/dashboard'))
        ->and(route('committees.roles', [$community, 'StuRa']))
        ->toBe(url($community->getShortCode().'/committees/StuRa'));
});

test('the realm parameter binds to the community', function (): void {
    $community = newCommunity();
    actingAsMember($community);

    $this->get(route('realms.dashboard', $community))->assertOk();
    $this->get('/this-realm-does-not-exist/dashboard')->assertNotFound();
});

test('every authenticated realm page has a breadcrumb', function (): void {
    // Not pages: redirects, form posts, guest views.
    $exempt = ['realm.logout.confirm', 'verification.notice', 'verification.verify', 'profile.emails.verify', 'identity-provider.register', 'two-factor.setup', 'terms.accept'];

    $missing = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $route): bool => in_array('GET', $route->methods(), true)
            && str_starts_with($route->uri(), '{realm}/')
            && in_array('auth', $route->gatherMiddleware(), true)
            && $route->getName() !== null
            && ! in_array($route->getName(), $exempt, true))
        ->map(fn (RoutingRoute $route): string => $route->getName())
        ->reject(fn (string $name): bool => Breadcrumbs::exists($name))
        ->values()
        ->all();

    expect($missing)->toBe([]);
});

test('the breadcrumbs of a nested committee role show the whole path', function (): void {
    $community = newCommunity();
    $parent = TestLdap::makeCommittee($community, 'parent');
    $child = TestLdap::makeCommittee($community, 'child', parentDn: $parent->getDn());
    TestLdap::makeRole($child, 'chair');
    actingAsAdmin($community);

    $this->get(route('committees.roles.members', [$community, 'child', 'chair']))
        ->assertOk()
        ->assertSeeHtml(route('realms.dashboard', $community))
        ->assertSeeHtml(route('committees.list', $community))
        ->assertSeeInOrder(['Committee parent', 'Committee child', 'Role chair']);
});
