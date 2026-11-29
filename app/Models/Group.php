<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * @property int $id
 * @property string $realm_uid
 * @property string $name
 * @property Realm $realm
 * @property Role[] $roles
 */
#[Fillable(['realm_uid', 'name'])]
#[Table(name: 'group')]
class Group extends Model
{
    /**
     * @return BelongsTo<Realm, $this>
     */
    public function realm(): Relation
    {
        return $this->belongsTo(Realm::class);
    }

    /**
     * @return BelongsToMany<Role, $this>
     */
    public function roles(): Relation
    {
        return $this->belongsToMany(Role::class, 'group_role_relation');
    }
}
