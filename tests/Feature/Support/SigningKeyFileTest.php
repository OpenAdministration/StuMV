<?php

use App\Services\Oidc\SigningKeyFile;
use Laravel\Passport\Passport;

test('keys configured via PASSPORT_*_KEY win over the key files, like Passport and the JWKS', function (): void {
    [$private] = makeRsaKeyPairAndJwks();
    config(['passport.private_key' => str_replace("\n", '\n', $private), 'passport.public_key' => null]);

    expect(SigningKeyFile::private()->contents())->toBe($private)
        ->and(SigningKeyFile::public()->contents())->toBe(file_get_contents(Passport::keyPath('oauth-public.key')));
});
