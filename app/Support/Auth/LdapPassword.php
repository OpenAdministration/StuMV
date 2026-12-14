<?php

namespace App\Support\Auth;

use Illuminate\Support\Facades\Hash;

/** userPassword values for OpenLDAP's argon2 module; cost from config/hashing.php. */
class LdapPassword
{
    public static function hash(string $password): string
    {
        return '{ARGON2}'.Hash::driver('argon2id')->make($password);
    }
}
