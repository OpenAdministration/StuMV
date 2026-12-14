<?php

namespace App\Models;

use App\Support\Sync\LdapSyncState;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * A role assigned to a group - or, with role_dn "cn=*,<committee dn>", all roles
 * of that committee, and with $recursive also those of every committee below it.
 *
 * @property string $group_dn
 * @property string $role_dn
 * @property bool $recursive
 */
#[Fillable([
    'group_dn',
    'role_dn',
    'recursive',
])]
#[Table(name: 'role_group_relation')]
class GroupMembership extends Model
{
    public const string WILDCARD = '*';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['recursive' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saved(fn (GroupMembership $m) => LdapSyncState::forgetForGroupDn((string) $m->group_dn));
        static::deleted(fn (GroupMembership $m) => LdapSyncState::forgetForGroupDn((string) $m->group_dn));
    }

    public static function wildcardDn(string $committeeDn): string
    {
        return 'cn='.self::WILDCARD.','.$committeeDn;
    }

    /**
     * @param  Builder<GroupMembership>  $query
     */
    #[Scope]
    protected function wildcards(Builder $query): void
    {
        $query->where('role_dn', 'like', 'cn='.self::WILDCARD.',%');
    }

    public function isWildcard(): bool
    {
        return $this->roleCn() === self::WILDCARD;
    }

    public function roleCn(): string
    {
        return substr(explode(',', $this->role_dn, 2)[0], 3);
    }

    public function committeeDn(): string
    {
        return explode(',', $this->role_dn, 2)[1] ?? '';
    }

    public function coversRole(string $committeeDn, string $roleCn): bool
    {
        if (! $this->isWildcard()) {
            return strcasecmp($this->role_dn, "cn=$roleCn,$committeeDn") === 0;
        }

        return strcasecmp($committeeDn, $this->committeeDn()) === 0
            || ($this->recursive && str_ends_with(strtolower($committeeDn), ','.strtolower($this->committeeDn())));
    }

    /**
     * The memberships this entry grants the group.
     *
     * @param  Collection<string, Collection<int, RoleMembership>>  $membershipsByRole  keyed "committee_dn|role_cn"
     * @return Collection<int, RoleMembership>
     */
    public function membershipsFrom(Collection $membershipsByRole): Collection
    {
        if (! $this->isWildcard()) {
            return $membershipsByRole->get($this->committeeDn().'|'.$this->roleCn(), collect());
        }

        return $membershipsByRole
            ->filter(fn (Collection $memberships, string $key): bool => $this->coversRole(...explode('|', $key, 2)))
            ->flatten(1);
    }

    /**
     * Entries that cover the role, whether directly or as a wildcard.
     *
     * @return Collection<int, GroupMembership>
     */
    public static function covering(string $committeeDn, string $roleCn): Collection
    {
        return self::query()
            ->where(fn (Builder $query) => $query->where('role_dn', "cn=$roleCn,$committeeDn")->orWhere(fn (Builder $query) => $query->wildcards()))
            ->get()
            ->filter(fn (GroupMembership $m): bool => $m->coversRole($committeeDn, $roleCn))
            ->values();
    }
}
