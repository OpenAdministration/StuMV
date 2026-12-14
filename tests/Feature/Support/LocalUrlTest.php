<?php

use App\Support\LocalUrl;

test('only urls of this app count as local', function (string $url, bool $local): void {
    expect(LocalUrl::isLocal(str_replace('{root}', rtrim(url('/'), '/'), $url)))->toBe($local);
})->with([
    'path' => ['/realm/profile', true],
    'root' => ['{root}', true],
    'own url' => ['{root}/realm/profile', true],
    'own url with query' => ['{root}?x=1', true],
    'protocol relative' => ['//evil.tld/', false],
    'backslash' => ['/\\evil.tld/', false],
    'tab' => ["/\t/evil.tld/", false],
    'newline' => ["/\n/evil.tld/", false],
    'carriage return before backslash' => ["/\r\\evil.tld/", false],
    'leading space' => [' //evil.tld/', false],
    'host extension' => ['{root}.evil.tld/', false],
    'userinfo' => ['{root}@evil.tld/', false],
    'port' => ['{root}:8080/', false],
    'foreign' => ['https://evil.tld/', false],
    'relative' => ['evil.tld', false],
]);

test('a foreign referer falls back', function (): void {
    request()->headers->set('referer', rtrim(url('/'), '/').'.evil.tld/');

    expect(LocalUrl::previous('/fallback'))->toBe('/fallback');
});
