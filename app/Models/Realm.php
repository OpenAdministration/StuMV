<?php

namespace App\Models;

use Database\Factories\RealmFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\WithoutIncrementing;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * @property string $uid
 * @property string $long_name
 * @property Domain[] $domains
 * @property Committee[] $committees
 * @property Group[] $groups
 * @property User[] $admins
 * @property User[] $members
 */
#[Fillable(['uid', 'long_name'])]
#[Table(name: 'realm', key: 'uid', keyType: 'string')]
#[WithoutIncrementing]
#[WithoutTimestamps]
class Realm extends Model
{
    /** @use HasFactory<RealmFactory> */
    use HasFactory;

    /**
     * @return HasMany<Domain, $this>
     */
    public function domains(): Relation
    {
        return $this->hasMany(Domain::class);
    }

    /**
     * @return HasMany<Committee, $this>
     */
    public function committees(): Relation
    {
        return $this->hasMany(Committee::class);
    }

    /**
     * @return HasMany<Group, $this>
     */
    public function groups(): Relation
    {
        return $this->hasMany(Group::class);
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function admins(): Relation
    {
        return $this->belongsToMany(User::class, 'realm_admin_relation');
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function members(): Relation
    {
        return $this->belongsToMany(User::class, 'realm_user_relation');
    }
}
