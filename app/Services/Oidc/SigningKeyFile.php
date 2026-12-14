<?php

namespace App\Services\Oidc;

use Laravel\Passport\Passport;
use Lcobucci\JWT\Signer\Key\InMemory;
use RuntimeException;

/** Passport's key pair as lcobucci/jwt keys, for tokens StuMV signs itself. */
final class SigningKeyFile
{
    public static function private(): InMemory
    {
        return self::load('private');
    }

    public static function public(): InMemory
    {
        return self::load('public');
    }

    /** Same order as Passport (and so the JWKS): PASSPORT_*_KEY from the config first, then the key file. */
    private static function load(string $type): InMemory
    {
        $configured = str_replace('\\n', "\n", (string) config("passport.{$type}_key"));
        if (trim($configured) !== '') {
            return InMemory::plainText($configured);
        }

        $file = "oauth-{$type}.key";
        $path = Passport::keyPath($file);

        if ($path === '') {
            throw new RuntimeException("No path configured for the Passport key {$file}.");
        }

        return InMemory::file($path);
    }
}
