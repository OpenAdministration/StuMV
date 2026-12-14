<?php

namespace App\Ldap;

use App\Ldap\Traits\SearchScopeTrait;
use LdapRecord\Models\OpenLDAP\User;
use LdapRecord\Models\Relations\HasManyIn;
use LdapRecord\Query\Model\Builder;

/**
 * @method static Builder<static> fromCommunity(string $uid)
 */
class Group extends \LdapRecord\Models\OpenLDAP\Group
{
    use SearchScopeTrait;

    public static function dnFrom(string $uid, string $cn): string
    {
        return "cn=$cn,".self::dnRoot($uid);
    }

    public static function shortNameFromDn(string $dn): string
    {
        return preg_match('/^cn=([^,]+)/i', $dn, $matches) ? $matches[1] : $dn;
    }

    public static function dnRoot(string $uid): string
    {
        return "ou=Groups,ou=$uid,ou=Communities,".config('ldap.connections.default.base_dn');
    }

    /** Whether the DN lies within the realm's groups; checked before any lookup, as find() is not realm-scoped. */
    public static function isInRealm(string $uid, string $dn): bool
    {
        return str_ends_with(strtolower($dn), strtolower(','.self::dnRoot($uid)));
    }

    public static function findInRealm(string $uid, string $dn): ?self
    {
        return self::isInRealm($uid, $dn) ? self::find($dn) : null;
    }

    /** @param Builder<Group> $query */
    public function scopeFromCommunity(Builder $query, string $uid): void
    {
        $query->setBaseDn("ou=Groups,ou=$uid,".Community::$rootDn);
    }

    #[\Override]
    public function members(): HasManyIn
    {
        return $this->hasManyIn([Role::class, User::class], 'uniquemember')->using($this, 'uniquemember');
    }

    public function users(): HasManyIn
    {
        return $this->hasManyIn([User::class], 'uniquemember')->using($this, 'uniquemember')->recursive();
    }
}
