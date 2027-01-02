<?php

namespace App\Support;

/** Guards redirect and link targets that come from the request (e.g. the Referer). */
final class LocalUrl
{
    public static function isLocal(string $url): bool
    {
        // Browsers drop tabs/newlines anywhere, so "/\t/evil.tld" would become "//evil.tld"
        if (preg_match('/[\x00-\x20\x7F]/', $url) === 1) {
            return false;
        }

        if (str_starts_with($url, '/')) {
            return ! str_starts_with($url, '//') && ! str_starts_with($url, '/\\');
        }

        $root = rtrim(url('/'), '/');

        return $url === $root || array_any(['/', '?', '#'], fn (string $separator): bool => str_starts_with($url, $root.$separator));
    }

    /** The previous URL if it belongs to this app, otherwise the fallback. */
    public static function previous(?string $fallback = null): string
    {
        $previous = url()->previous($fallback ?? false);

        return self::isLocal($previous) ? $previous : ($fallback ?? url('/'));
    }
}
