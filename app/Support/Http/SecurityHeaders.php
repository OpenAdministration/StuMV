<?php

namespace App\Support\Http;

use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Hardening headers for every response, independent of the CSP toggle. */
final class SecurityHeaders
{
    public static function apply(Response $response): void
    {
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        // reset and invitation tokens live in URL paths; back() still needs the same-origin referrer
        $response->headers->set('Referrer-Policy', 'same-origin');
        $response->headers->set('X-Frame-Options', 'DENY');

        if (Str::startsWith((string) config('app.url'), 'https://')) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }
    }
}
