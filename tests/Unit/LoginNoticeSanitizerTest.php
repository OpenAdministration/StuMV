<?php

use App\Models\RealmBranding;

test('formatting and lists survive sanitizing', function (): void {
    $html = '<p><strong>Wartung</strong> am <em>Montag</em></p><ul><li>eins</li></ul>';

    expect(RealmBranding::sanitizeNotice($html))->toBe($html);
});

test('links open in a new tab without access to the opener', function (): void {
    expect(RealmBranding::sanitizeNotice('<a href="https://example.org">Hilfe</a>'))
        ->toBe('<a href="https://example.org" target="_blank" rel="noopener noreferrer">Hilfe</a>');
});

test('scripts, event handlers and javascript links are removed', function (): void {
    expect(RealmBranding::sanitizeNotice('<p onclick="x()">Hi</p><script>alert(1)</script><a href="javascript:alert(1)">x</a>'))
        ->toBe('<p>Hi</p><a target="_blank" rel="noopener noreferrer">x</a>');
});

test('an empty notice stays empty', function (): void {
    expect(RealmBranding::sanitizeNotice(null))->toBe('');
});
