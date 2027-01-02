<?php

use App\Http\Middleware\TrustHosts;

test('only the APP_URL host is trusted', function (): void {
    config(['app.url' => 'https://stumv.example.org']);

    $hosts = array_filter(resolve(TrustHosts::class)->hosts());

    expect($hosts)->toHaveCount(1);
    expect(preg_match('{'.$hosts[0].'}i', 'stumv.example.org'))->toBe(1);
    expect(preg_match('{'.$hosts[0].'}i', 'evil.example'))->toBe(0);
    expect(preg_match('{'.$hosts[0].'}i', 'sub.stumv.example.org'))->toBe(0);
});
