<?php

namespace App\Models;

use App\Support\LdapSyncState;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $group_dn
 * @property string $role_dn
 */
#[Fillable([
    'group_dn',
    'role_dn',
])]
#[Table(name: 'role_group_relation')]
class GroupMembership extends Model
{
    protected static function booted(): void
    {
        static::saved(fn (GroupMembership $m) => LdapSyncState::forgetForGroupDn((string) $m->group_dn));
        static::deleted(fn (GroupMembership $m) => LdapSyncState::forgetForGroupDn((string) $m->group_dn));
    }

    /** @return HasMany<Role, $this> */
    public function roles(): HasMany
    {
        return $this->hasMany(Role::class);
    }
}
