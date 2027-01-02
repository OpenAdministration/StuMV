<?php

use App\Support\Auth\Totp;

// RFC 6238 appendix B, SHA256, truncated to six digits
test('codes match the RFC 6238 test vectors', function (int $timestamp, string $code): void {
    expect(Totp::code('12345678901234567890123456789012', $timestamp))->toBe($code);
})->with([
    [59, '119246'],
    [1111111109, '084774'],
    [1234567890, '819424'],
    [2000000000, '698825'],
]);

test('a code from the neighbouring time step is accepted, one further away is not', function (): void {
    $secret = '12345678901234567890';
    $now = 1111111109;

    expect(Totp::verify($secret, Totp::code($secret, $now - Totp::PERIOD), $now))->toBeTrue()
        ->and(Totp::verify($secret, Totp::code($secret, $now + Totp::PERIOD), $now))->toBeTrue()
        ->and(Totp::verify($secret, Totp::code($secret, $now - 2 * Totp::PERIOD), $now))->toBeFalse();
});

test('malformed codes are rejected', function (string $code): void {
    expect(Totp::verify('12345678901234567890', $code, 59))->toBeFalse();
})->with(['', '28708', '2870822', 'abcdef', ' 287082']);

test('a code with a trailing line break is not well-formed', function (): void {
    expect(Totp::isWellFormed('287082'))->toBeTrue()
        ->and(Totp::isWellFormed("287082\n"))->toBeFalse();
});

test('the provisioning uri carries the base32 secret and the parameters', function (): void {
    $uri = Totp::provisioningUri('12345678901234567890', 'StuMV Demo', 'jdoe');

    expect($uri)->toStartWith('otpauth://totp/StuMV%20Demo%3Ajdoe?')
        ->toContain('secret=GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ')
        ->toContain('algorithm=SHA256')
        ->toContain('digits=6')
        ->toContain('period=30');
});
