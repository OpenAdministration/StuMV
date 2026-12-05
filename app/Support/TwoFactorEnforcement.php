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

        if (RealmSecuritySetting::twoFactorModeFor($user->realm) !== TwoFactorMode::Required) {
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

        return true;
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
