<?php

namespace App\Support;

/** Guards redirect and link targets that come from the request (e.g. the Referer). */
final class LocalUrl
{
    public static function isLocal(string $url): bool
    {
        if (str_starts_with($url, '/')) {
            return ! str_starts_with($url, '//') && ! str_starts_with($url, '/\\');
        }

        $root = rtrim(url('/'), '/');

        return $url === $root || array_any(['/', '?', '#'], fn (string $separator): bool => str_starts_with($url, $root.$separator));
    }

    /** The previous URL if it belongs to this app, otherwise the fallback. */
    public static function previous(?string $fallback = null): string
    {
        $previous = url()->previous();

        return self::isLocal($previous) ? $previous : ($fallback ?? url('/'));
    }
}
