<?php

namespace App\Support;

/** Escapes values for LIKE patterns; MariaDB and PostgreSQL both default to `\` as escape character. */
final class Like
{
    public static function escape(string $value): string
    {
        return addcslashes($value, '\\%_');
    }

    public static function contains(string $value): string
    {
        return '%'.self::escape($value).'%';
    }

    public static function endsWith(string $value): string
    {
        return '%'.self::escape($value);
    }
}
