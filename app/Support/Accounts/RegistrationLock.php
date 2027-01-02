<?php

namespace App\Support\Accounts;

use App\Ldap\User as LdapUser;
use App\Models\User;
use Illuminate\Support\Facades\Date;

/**
 * Self-registered accounts stay locked in LDAP until their email is confirmed,
 * so services binding against LDAP directly don't accept unconfirmed accounts.
 *
 * The lock holds the registration time rather than the permanent value
 * 00000101000000Z an admin lock uses, so confirming never lifts an admin lock.
 * It relies on the password policy having no pwdLockoutDuration.
 */
final class RegistrationLock
{
    public const string ADMIN_LOCK = '00000101000000Z';

    public static function value(): string
    {
        return Date::now('UTC')->format('YmdHis\Z');
    }

    /**
     * $entry must have pwdAccountLockedTime selected; it is operational.
     *
     * @phpstan-assert-if-true LdapUser $entry
     */
    public static function isHeld(?LdapUser $entry): bool
    {
        $lockedAt = $entry?->getFirstAttribute('pwdAccountLockedTime');

        return is_string($lockedAt) && $lockedAt !== self::ADMIN_LOCK;
    }

    public static function release(User $user): void
    {
        if ($user->uid === null) {
            return;
        }

        $entry = LdapUser::query()->select(['*', 'pwdAccountLockedTime'])->findByGuid($user->uid);

        if (self::isHeld($entry)) {
            $entry->removeAttribute('pwdAccountLockedTime');
            $entry->save();
        }
    }
}
