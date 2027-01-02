<?php

use App\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * PreventRequestForgery::handle() always passes every request through during
 * a Pest/PHPUnit run - runningUnitTests() short-circuits it regardless of
 * $except - so an actual HTTP request can never exercise real CSRF
 * enforcement here. Checking the configured exemption patterns directly is
 * the only way to catch a regression like the one this file guards against:
 * an OIDC client's server-to-server /oauth/token call (no session, no CSRF
 * token to give) getting rejected with 419 right after an otherwise
 * successful login+consent, because routes/web.php's "web" middleware group
 * wraps Passport's own routes/web.php too - even though Passport itself
 * deliberately registers /token et al. with only 'throttle', not 'web'.
 */
test('the OIDC/OAuth machine endpoints are exempt from CSRF verification', function (): void {
    $excluded = new VerifyCsrfToken(app(), resolve('encrypter'))->getExcludedPaths();

    foreach ([
        'demo/oauth/token',
        'demo/oauth/end-session',
        'demo/oauth/revoke',
        'demo/oauth/introspect',
        'demo/identity-provider/some-provider-id/backchannel-logout',
    ] as $path) {
        expect(collect($excluded)->contains(fn (string $pattern): bool => Str::is($pattern, $path)))
            ->toBeTrue("$path should be CSRF-exempt");
    }
});

test('the browser-facing OAuth authorization endpoints still require CSRF verification', function (): void {
    $excluded = new VerifyCsrfToken(app(), resolve('encrypter'))->getExcludedPaths();

    foreach ([
        'demo/oauth/authorize',
        // session-authenticated (transient API token cookie)
        'demo/oauth/token/refresh',
    ] as $path) {
        expect(collect($excluded)->contains(fn (string $pattern): bool => Str::is($pattern, $path)))
            ->toBeFalse("$path should still require CSRF verification");
    }
});

test('the device authorization grant is not offered', function (): void {
    expect(collect(Route::getRoutes()->getRoutesByName())->keys()->filter(fn (string $name): bool => str_contains($name, 'device')))
        ->toBeEmpty();

    $this->get('/'.newCommunity()->getShortCode().'/oauth/device')->assertNotFound();
});
