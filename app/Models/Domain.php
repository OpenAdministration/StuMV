<?php

namespace App\Models;

use Database\Factories\DomainFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * @property int $id
 * @property string $realm_uid
 * @property bool $active_mail
 * @property bool $for_registration
 * @property string $name
 * @property Realm $realm
 */
#[Fillable(['name', 'realm_uid', 'for_registration'])]
#[Table(name: 'domain')]
class Domain extends Model
{
    /** @use HasFactory<DomainFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Realm, $this>
     */
    public function realm(): Relation
    {
        return $this->belongsTo(Realm::class);
    }
}
