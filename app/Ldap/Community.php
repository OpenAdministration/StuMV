<?php

namespace App\Ldap;

use App\Ldap\Traits\RoutableEntry;
use App\Ldap\Traits\SearchScopeTrait;
use App\Models\Realm;
use Illuminate\Contracts\Routing\UrlRoutable;
use Illuminate\Support\Facades\URL;
use LdapRecord\Laravel\ImportableFromLdap;
use LdapRecord\Laravel\LdapImportable;
use LdapRecord\Models\OpenLDAP\Group;
use LdapRecord\Models\OpenLDAP\OrganizationalUnit;
use LdapRecord\Query\Model\Builder;

/**
 * @property ?array<int, string> $ou
 * @property ?array<int, string> $description
 */
class Community extends OrganizationalUnit implements LdapImportable, UrlRoutable
{
    use ImportableFromLdap;
    use RoutableEntry;
    use SearchScopeTrait;

    public static string $rootDn = 'ou=Communities,{base}';

    /**
     * The dedicated realm superadmins live under - not a "real" community:
     * no admins/moderators/committees/domains/API or OIDC clients of its
     * own, see generateSkeleton(). Its members get moderator/admin/
     * superadmin rights everywhere via CommunityPolicy instead.
     */
    public const ADMIN_REALM_UID = 'admin';

    public static function rootDn(): string
    {
        // would be nice if we could substitute a bit more elegant
        return 'ou=Communities,'.config('ldap.connections.default.base_dn');
    }

    public static function findByUid(string $uid): ?self
    {
        return self::query()
            ->whereEquals('ou', $uid)
            ->first();
    }

    public static function findOrFailByUid(string $uid): self
    {
        return self::findByUid($uid) ?? abort(404);
    }

    /**
     * Resolves the login URL for a realm uid, falling back to the generic
     * realm picker if it's absent or no longer exists - shared by every
     * place that sends a user back to a login page (post-logout, session
     * timeout, forced logout) without necessarily having an Authenticatable
     * to hand.
     */
    public static function loginUrlFor(?string $uid): string
    {
        if ($uid && self::findByUid($uid)) {
            return route('realm.login', ['realm' => $uid]);
        }

        return route('login');
    }

    /**
     * The OpenID Connect `iss` value for a realm - every id_token, the
     * discovery document's own `issuer`, and every logout_token's `iss` must
     * agree on this exact string (App\Http\Controllers\Oidc\RealmDiscoveryController,
     * App\Services\Oidc\IdTokenResponse, App\Services\Oidc\BackChannelLogoutTokenBuilder) -
     * a relying party that validates the issuer (as spec-compliant OIDC
     * clients are expected to) rejects the token outright otherwise. Forces
     * https the same way for all three callers too (config('openid.forceHttps'),
     * default true) - the discovery document and the id_token/logout_token
     * are built from entirely different requests (the discovery GET vs. the
     * token POST vs. a queued logout job with no request at all), so without
     * forcing it here centrally, whichever one happened not to be accessed
     * over https would disagree with the other two on scheme alone.
     *
     * @return non-empty-string
     */
    public static function issuerFor(string $uid): string
    {
        if (config('openid.forceHttps', true)) {
            URL::forceScheme('https');
        }

        $issuer = rtrim(URL::to('/'.$uid), '/');
        if ($issuer === '') {
            throw new \RuntimeException("No issuer URL for realm {$uid}.");
        }

        return $issuer;
    }

    public function getShortCode(): string
    {
        return $this->getFirstAttribute('ou') ?? throw new \LogicException('Community entry without ou.');
    }

    /** @return string */
    public function getLongName()
    {
        return $this->description[0] ?? '';
    }

    public static function peopleDnFor(string $uid): string
    {
        return "ou=People,ou=$uid,".self::rootDn();
    }

    public function peopleDn(): string
    {
        return 'ou=People,'.$this->getDn();
    }

    public function isAdminRealm(): bool
    {
        return $this->getShortCode() === self::ADMIN_REALM_UID;
    }

    /**
     * Derives the realm a specific physical LDAP entry belongs to directly
     * from its own DN - a physical entry lives under at most one community's
     * People branch, so no query is needed. Returns null for an entry that
     * isn't (yet) placed under any community's People branch (e.g. still in
     * the flat legacy ou=People, or the superadmin-only "admin" realm).
     */
    public static function membershipFor(User $ldapUser): ?string
    {
        if (preg_match('/^uid=[^,]+,ou=People,ou=([0-9A-Za-z_\-]+),'.self::rootDn().'$/', (string) $ldapUser->getDn(), $matches)) {
            return $matches[1];
        }

        return null;
    }

    #[\Override]
    protected static function boot(): void
    {
        parent::boot();

        static::addGlobalScope('limitResults', static function (Builder $builder): void {
            // ->list() restricts this to direct (one-level) children of
            // ou=Communities - without it, a subtree search also matches
            // every nested OU (each community's own People/Groups/Committees/
            // Domains branches, and every sub-committee within them) as if
            // they were communities in their own right.
            $builder->in(self::$rootDn)
                ->list()
                ->where('ou', '!=', 'Communities');
        });
    }

    public function getRouteKeyName(): string
    {
        return 'ou';
    }

    public function moderatorsGroup(): Group
    {
        // one level only: committees below have "cn=moderators" groups of their own
        return Group::query()->in($this->getDn())->list()->where('cn', 'moderators')->firstOrFail();
    }

    public function adminsGroup(): Group
    {
        return Group::query()->in($this->getDn())->list()->where('cn', 'admins')->firstOrFail();
    }

    /**
     * @param  bool  $full  Whether to also create Groups/Committees/Domains
     *                      and the admins/moderators groups. The dedicated
     *                      "admin" superadmin realm needs none of that - it
     *                      only ever holds People, and its members already
     *                      get moderator/admin/superadmin rights everywhere
     *                      via CommunityPolicy, not through its own groups.
     */
    public function generateSkeleton(bool $full = true): void
    {
        $this->save();
        Realm::ensure($this->getShortCode());

        $ous = $full
            ? ['People' => 'The People', 'Groups' => 'The Groups', 'Committees' => 'The Committees', 'Domains' => 'The Domains']
            : ['People' => 'The People'];

        foreach ($ous as $ouName => $ouDescription) {
            $ou = new OrganizationalUnit([
                'ou' => $ouName,
                'description' => $ouDescription,
            ]);
            $ou->setDn("ou=$ouName,".$this->getDn());
            $ou->save();
        }

        if (! $full) {
            return;
        }

        foreach (['admins', 'moderators'] as $gName) {
            $g = new Group([
                'cn' => $gName,
                'uniqueMember' => '',
            ]);
            $g->setDn("cn=$gName,".$this->getDn());
            $g->save();
        }
    }
}
