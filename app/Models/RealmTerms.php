<?php

namespace App\Models;

use App\Models\Concerns\RecordsActions;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $realm
 * @property bool $enabled
 */
#[Fillable(['realm', 'enabled'])]
#[Table(name: 'realm_terms')]
class RealmTerms extends Model
{
    use RecordsActions;

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
        ];
    }

    public static function forRealm(string $realmUid): ?self
    {
        return static::where('realm', $realmUid)->first();
    }

    protected function activityLogName(): string
    {
        return 'realm_terms';
    }
}
