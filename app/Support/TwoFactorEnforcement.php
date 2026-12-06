<?php

namespace App\Support;

use App\Enums\TwoFactorMode;
use App\Ldap\Community;
use App\Ldap\User as LdapUser;
use App\Models\RealmSecuritySetting;
use App\Models\User;
use Illuminate\Contracts\Session\Session;

/**
 * Decides whether a signed-in account still has to set up a TOTP token before
 * it may use anything else. Logins through an external identity provider are
 * exempt: second factors are that provider's business.
 */
class TwoFactorEnforcement
{
    private const string IDENTITY_PROVIDER_LOGIN = 'auth_via_identity_provider';

    private const string ENROLLED = 'two_factor_enrolled';

    public static function markIdentityProviderLogin(Session $session): void
    {
        $session->put(self::IDENTITY_PROVIDER_LOGIN, true);
    }

    public static function markEnrolled(Session $session): void
    {
        $session->put(self::ENROLLED, true);
    }

    public static function forgetEnrolled(Session $session): void
    {
        $session->forget(self::ENROLLED);
    }

    public static function requiresEnrollment(User $user, Session $session): bool
    {
        if ($session->get(self::IDENTITY_PROVIDER_LOGIN) || $session->get(self::ENROLLED)) {
            return false;
        }

        $mode = RealmSecuritySetting::twoFactorModeFor($user->realm);
        if ($mode === TwoFactorMode::Off || $mode === TwoFactorMode::Optional) {
            return false;
        }

        $ldapUser = $user->ldapOrNull();

        if ($ldapUser === null) {
            return false;
        }

        if ($ldapUser->hasTotp()) {
            self::markEnrolled($session);

            return false;
        }

        return self::isMandatoryFor((string) $user->realm, $ldapUser);
    }

    /** Whether the realm leaves this person no choice but to have a token. */
    public static function isMandatoryFor(string $realmUid, LdapUser $ldapUser): bool
    {
        return match (RealmSecuritySetting::twoFactorModeFor($realmUid)) {
            TwoFactorMode::Required => true,
            TwoFactorMode::RequiredForStaff => self::isStaff($realmUid, $ldapUser),
            default => false,
        };
    }

    private static function isStaff(string $realmUid, LdapUser $ldapUser): bool
    {
        $community = Community::findByUid($realmUid);

        if (! $community instanceof Community) {
            return false;
        }

        // everyone in the superadmin realm is staff everywhere
        if ($community->isAdminRealm()) {
            return true;
        }

        return $community->adminsGroup()->members()->exists($ldapUser)
            || $community->moderatorsGroup()->members()->exists($ldapUser);
    }

    /** Also when the realm turned it off, so an existing token can still be removed. */
    public static function showsProfilePage(string $realmUid, string $username): bool
    {
        if (RealmSecuritySetting::twoFactorModeFor($realmUid) !== TwoFactorMode::Off) {
            return true;
        }

        $community = Community::findByUid($realmUid);

        return $community instanceof Community
            && (bool) LdapUser::query()->in($community->peopleDn())->where('uid', '=', $username)->first()?->hasTotp();
    }
}
