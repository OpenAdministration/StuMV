<?php

namespace App\Support\Auth;

use Com\Tecnick\Barcode\Barcode;
use ParagonIE\ConstantTime\Base32;

/**
 * RFC 6238 helpers for enrolling an authenticator app. Logins never use
 * verify(): there the code goes to OpenLDAP's otp overlay as part of the bind.
 * The parameters must match cn=totp,ou=Policies (docker/openldap/bootstrap/00-base.ldif).
 */
class Totp
{
    public const int DIGITS = 6;

    public const int PERIOD = 30;

    public const int WINDOW = 1;

    public const string ALGORITHM = 'sha256';

    public static function generateSecret(): string
    {
        return random_bytes(32);
    }

    public static function base32(string $secret): string
    {
        return Base32::encodeUpperUnpadded($secret);
    }

    public static function provisioningUri(string $secret, string $issuer, string $account): string
    {
        return 'otpauth://totp/'.rawurlencode($issuer.':'.$account).'?'.http_build_query([
            'secret' => self::base32($secret),
            'issuer' => $issuer,
            'algorithm' => strtoupper(self::ALGORITHM),
            'digits' => self::DIGITS,
            'period' => self::PERIOD,
        ], encoding_type: PHP_QUERY_RFC3986);
    }

    public static function qrCodeSvg(string $uri): string
    {
        return (new Barcode)
            ->getBarcodeObj('QRCODE,M', $uri, -5, -5, 'black', [0, 0, 0, 0])
            ->setBackgroundColor('white')
            ->getInlineSvgCode();
    }

    public static function code(string $secret, ?int $timestamp = null): string
    {
        return self::codeForStep($secret, intdiv($timestamp ?? time(), self::PERIOD));
    }

    public static function verify(string $secret, string $code, ?int $timestamp = null): bool
    {
        if (! self::isWellFormed($code)) {
            return false;
        }

        $step = intdiv($timestamp ?? time(), self::PERIOD);

        return array_any(range(-self::WINDOW, self::WINDOW), fn ($offset) => hash_equals(self::codeForStep($secret, $step + $offset), $code));
    }

    public static function isWellFormed(string $code): bool
    {
        return preg_match('/^\d{'.self::DIGITS.'}\z/', $code) === 1;
    }

    private static function codeForStep(string $secret, int $step): string
    {
        $hash = hash_hmac(self::ALGORITHM, pack('J', $step), $secret, true);
        $offset = ord($hash[strlen($hash) - 1]) & 0x0F;
        $value = ((ord($hash[$offset]) & 0x7F) << 24)
            | (ord($hash[$offset + 1]) << 16)
            | (ord($hash[$offset + 2]) << 8)
            | ord($hash[$offset + 3]);

        return str_pad((string) ($value % 10 ** self::DIGITS), self::DIGITS, '0', STR_PAD_LEFT);
    }
}
