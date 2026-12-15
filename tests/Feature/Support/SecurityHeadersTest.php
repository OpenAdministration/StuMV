<?php

test('responses carry the hardening headers, also with CSP off and for unknown URLs', function (string $path): void {
    config(['app.csp_enabled' => false, 'app.url' => 'https://stumv.example.org']);

    $this->get($path)
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'same-origin')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Strict-Transport-Security', 'max-age=31536000');
})->with(['/login', '/no/such/page/at/all']);

test('HSTS is only sent when the app runs on https', function (): void {
    config(['app.url' => 'http://localhost']);

    $this->get('/login')->assertHeaderMissing('Strict-Transport-Security');
});
