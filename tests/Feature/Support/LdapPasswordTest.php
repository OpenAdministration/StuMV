<?php

use App\Support\Auth\LdapPassword;

test('ldap passwords are argon2id hashes with the configured cost', function (): void {
    config(['hashing.argon' => ['memory' => 2048, 'threads' => 1, 'time' => 2]]);

    $hash = LdapPassword::hash('secret');

    expect($hash)->toStartWith('{ARGON2}$argon2id$v=19$m=2048,t=2,p=1$')
        ->and(password_verify('secret', substr($hash, strlen('{ARGON2}'))))->toBeTrue();
});
