<?php

namespace App\Ldap;

use App\Ldap\Traits\SearchScopeTrait;
use App\Models\User;
use Illuminate\Support\Arr;
use LdapRecord\Models\Attributes\DistinguishedNameBuilder;
use LdapRecord\Models\OpenLDAP\Group;
use LdapRecord\Models\OpenLDAP\OrganizationalUnit;
use LdapRecord\Query\Model\Builder;

/**
 * @method static Builder<static> fromCommunity(string $uid)
 */
class Committee extends OrganizationalUnit
{
    use SearchScopeTrait;

    public static function dnFrom(string $uid, string $ou, string $parentDn = ''): string
    {
        return "ou=$ou,".($parentDn !== '' ? $parentDn : self::dnRoot($uid));
    }

    /**
     * @param  Builder<Committee>  $query
     * @return Builder<Committee>
     */
    public static function scopeFromCommunity(Builder $query, string $uid): Builder
    {
        return $query->in(self::dnRoot($uid))
            ->whereNotEquals('ou', 'Committees');
    }

    public static function dnRoot(string $uid): string
    {
        return "ou=Committees,ou=$uid,ou=Communities,{base}";
    }

    /**
     * Same as dnRoot(), but with {base} substituted for the connection's
     * real base DN - needed to compare against plain-string DN columns in
     * the database (e.g. role_user_relation.committee_dn), which store the
     * fully resolved DN, never the literal "{base}" placeholder.
     */
    public static function dnRootResolved(string $uid): string
    {
        return "ou=Committees,ou=$uid,".Community::rootDn();
    }

    /** Whether the DN lies within the realm's committees; checked before any lookup, as find() is not realm-scoped. */
    public static function isInRealm(string $uid, string $dn): bool
    {
        return str_ends_with(strtolower($dn), strtolower(','.self::dnRootResolved($uid)));
    }

    public static function findInRealm(string $uid, string $dn): ?self
    {
        return self::isInRealm($uid, $dn) ? self::find($dn) : null;
    }

    /** One of the committee's assignable roles, never its moderators group or anything outside the realm. */
    public static function findRoleInRealm(string $uid, string $committeeDn, string $roleCn): ?Role
    {
        return self::findInRealm($uid, $committeeDn)?->roles()->where('cn', '=', $roleCn)->first();
    }

    /**
     * DNs of the committees whose own moderators group $user is in, in one
     * query (descendants of these are moderated too, see isWithin()).
     *
     * @return list<string>
     */
    public static function directlyModeratedDns(string $uid, User $user): array
    {
        $ldapUser = $user->ldapOrNull();
        if ($ldapUser === null) {
            return [];
        }

        $groups = Group::query()->in(self::dnRoot($uid))
            ->where('cn', '=', 'moderators')
            ->where('uniqueMember', '=', $ldapUser->getDn())
            ->get();

        $dns = [];
        foreach ($groups as $group) {
            $dn = $group->getParentDn();
            if ($dn !== null) {
                $dns[] = $dn;
            }
        }

        return $dns;
    }

    /** @param  list<string>  $dns */
    public static function isWithin(string $dn, array $dns): bool
    {
        $dn = strtolower($dn);

        return array_any($dns, fn (string $other): bool => $dn === strtolower($other) || str_ends_with($dn, ','.strtolower($other)));
    }

    public function parentCommittee(): ?Committee
    {
        $parentDn = $this->getParentDn();
        if ($parentDn === null || ! str_contains($parentDn, ',ou=Committees,')) {
            return null;
        }

        return self::findOrFail($parentDn);
    }

    public function getFullName(): string
    {
        return $this->getFirstAttribute('description');
    }

    public function getShortName(): string
    {
        return $this->getFirstAttribute('ou');
    }

    /** @return array<int, string> */
    public function committeePath(): array
    {
        $dn = new DistinguishedNameBuilder($this->getDn());
        $ous = $dn->pop(5); // only real parents are left
        $ous = $ous->components();

        return array_reverse(Arr::map($ous, fn ($entry) => $entry[1]));
    }

    /**
     * @return Builder<Role> the roles directly inside this committee
     */
    public function roles(): Builder
    {
        return Role::query()
            ->list()
            ->setBaseDn($this->getDn())
            ->whereNotEquals('cn', 'moderators');
    }

    /**
     * The hidden LDAP group backing this committee's own moderators, scoped
     * to this committee and its descendants (see hasModerator()). Unlike
     * regular roles, membership is direct LDAP group membership - no
     * RoleMembership/date-range tracking, mirroring Community::moderatorsGroup().
     * Self-heals (creates the group on first access) so committees that
     * existed before this feature shipped don't need a manual backfill.
     */
    public function moderatorsGroup(): Group
    {
        // ->list() restricts this to a direct (one-level) child of this
        // committee's own DN - without it, the default subtree scope would
        // also match a *descendant* committee's own "cn=moderators" group,
        // since committees can be nested arbitrarily deep.
        $group = Group::query()->in($this->getDn())->list()->where('cn', 'moderators')->first();

        if ($group === null) {
            $group = new Group([
                'cn' => 'moderators',
                'uniqueMember' => '',
            ]);
            $group->setDn('cn=moderators,'.$this->getDn());
            $group->save();
        }

        return $group;
    }

    /**
     * Whether $user is a direct member of this committee's own moderators
     * group - unlike hasModerator(), this does not walk ancestors. Callers
     * that already know an ancestor's status (e.g. while walking a tree
     * top-down) should use this to check just the one additional level
     * instead of re-walking the whole chain via hasModerator().
     */
    public function isDirectModerator(User $user): bool
    {
        return $this->moderatorsGroup()->members()->exists($user->ldap());
    }

    /**
     * Whether $user moderates this committee - either directly (member of
     * this committee's own moderators group) or by moderating an ancestor
     * committee, since a committee-moderator's authority extends to the
     * committee they were assigned plus all of its descendants.
     */
    public function hasModerator(User $user): bool
    {
        $current = $this;

        while ($current !== null) {
            if ($current->isDirectModerator($user)) {
                return true;
            }

            $current = $current->parentCommittee();
        }

        return false;
    }

    public static function findByName(string $uid, string $name): ?self
    {
        return self::fromCommunity($uid)->where('ou', $name)->first();
    }

    public static function findByNameOrFail(string|Community $community, string $name): self
    {
        if ($community instanceof Community) {
            $uid = $community->getFirstAttribute('ou');
        } else {
            $uid = $community;
        }

        return self::fromCommunity($uid)->where('ou', $name)->first() ?? abort(404);
    }
}
