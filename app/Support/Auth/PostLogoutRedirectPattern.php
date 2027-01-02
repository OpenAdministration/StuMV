<?php

namespace App\Support\Auth;

/**
 * A registered post-logout redirect URI: exact, or with one trailing `*`
 * after a path slash, so scheme, host and port are always fixed.
 */
final class PostLogoutRedirectPattern
{
    public static function isValid(string $pattern): bool
    {
        $prefix = self::prefix($pattern);

        if (str_contains($prefix, '*') || ! filter_var($prefix, FILTER_VALIDATE_URL)) {
            return false;
        }

        if ($prefix === $pattern) {
            return true;
        }

        return str_starts_with((string) parse_url($prefix, PHP_URL_PATH), '/');
    }

    public static function matches(string $pattern, string $uri): bool
    {
        if (! self::isValid($pattern)) {
            return false;
        }

        $prefix = self::prefix($pattern);

        if ($prefix === $pattern) {
            return $uri === $pattern;
        }

        return str_starts_with($uri, $prefix) && self::origin($uri) === self::origin($prefix);
    }

    /**
     * @param  array<int, string>  $patterns
     */
    public static function matchesAny(array $patterns, string $uri): bool
    {
        return array_any($patterns, fn (string $pattern): bool => self::matches($pattern, $uri));
    }

    private static function prefix(string $pattern): string
    {
        return str_ends_with($pattern, '*') ? substr($pattern, 0, -1) : $pattern;
    }

    /** @return array{mixed, mixed, mixed, mixed} */
    private static function origin(string $uri): array
    {
        $parts = parse_url($uri) ?: [];

        return [$parts['scheme'] ?? null, $parts['user'] ?? null, $parts['host'] ?? null, $parts['port'] ?? null];
    }
}
