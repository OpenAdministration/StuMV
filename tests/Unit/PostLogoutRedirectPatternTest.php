<?php

use App\Support\Auth\PostLogoutRedirectPattern;

test('patterns are validated', function (string $pattern, bool $valid): void {
    expect(PostLogoutRedirectPattern::isValid($pattern))->toBe($valid);
})->with([
    'exact' => ['https://app.example.com/logged-out', true],
    'exact without path' => ['https://app.example.com', true],
    'trailing wildcard after slash' => ['https://app.example.com/*', true],
    'trailing wildcard after nested path' => ['https://app.example.com/app/*', true],
    'wildcard in host' => ['https://app.example.com*', false],
    'wildcard after port' => ['https://app.example.com:8443*', false],
    'wildcard subdomain' => ['https://*.example.com/', false],
    'wildcard in the middle' => ['https://app.example.com/*/done', false],
    'not a url' => ['not a url', false],
]);

test('uris are matched against patterns', function (string $pattern, string $uri, bool $matches): void {
    expect(PostLogoutRedirectPattern::matches($pattern, $uri))->toBe($matches);
})->with([
    'exact' => ['https://app.example.com/bye', 'https://app.example.com/bye', true],
    'exact with suffix' => ['https://app.example.com/bye', 'https://app.example.com/bye/more', false],
    'wildcard suffix' => ['https://app.example.com/*', 'https://app.example.com/any/path?x=1', true],
    'host extension' => ['https://app.example.com*', 'https://app.example.com.evil.tld/', false],
    'userinfo' => ['https://app.example.com*', 'https://app.example.com@evil.tld/', false],
    'port extension' => ['https://app.example.com:8443*', 'https://app.example.com:84439/', false],
    'other host' => ['https://app.example.com/*', 'https://evil.example.com/', false],
    'other scheme' => ['https://app.example.com/*', 'http://app.example.com/', false],
    'backslash path' => ['https://app.example.com/*', 'https://app.example.com/\\evil.tld', true],
]);
