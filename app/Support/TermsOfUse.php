<?php

namespace App\Support;

use App\Ldap\Community;
use App\Models\RealmTerms;
use App\Models\RealmTermsVersion;
use App\Models\TermsAcceptance;
use Illuminate\Contracts\Session\Session;

/** A realm's terms of use and who agreed to which version. */
class TermsOfUse
{
    private const string CHECKED = 'terms_of_use_checked';

    /** The version people have to agree to, null while switched off or never written. */
    public static function current(string $realmUid): ?RealmTermsVersion
    {
        if (! RealmTerms::forRealm($realmUid)?->enabled) {
            return null;
        }

        return RealmTermsVersion::latestFor($realmUid);
    }

    /** Link to the public page while the realm of the current page has terms in force. */
    public static function publicUrl(mixed $realm): ?string
    {
        if (! $realm instanceof Community || self::current($realm->getShortCode()) === null) {
            return null;
        }

        return route('realm.terms', $realm);
    }

    public static function hasAccepted(RealmTermsVersion $version, string $username): bool
    {
        return $version->acceptances()->where('realm', $version->realm)->where('username', $username)->exists();
    }

    public static function acceptedEarlierVersion(string $realmUid, string $username): bool
    {
        return TermsAcceptance::where('realm', $realmUid)->where('username', $username)->exists();
    }

    public static function accept(RealmTermsVersion $version, string $username): void
    {
        TermsAcceptance::firstOrCreate([
            'realm_terms_version_id' => $version->id,
            'realm' => $version->realm,
            'username' => $username,
        ]);
    }

    /** Checked once per session, so a new version applies from the next login on. */
    public static function requiresAcceptance(string $realmUid, string $username, Session $session): bool
    {
        if ($session->get(self::CHECKED)) {
            return false;
        }

        $version = self::current($realmUid);

        if ($version === null || self::hasAccepted($version, $username)) {
            self::markChecked($session);

            return false;
        }

        return true;
    }

    public static function markChecked(Session $session): void
    {
        $session->put(self::CHECKED, true);
    }
}
