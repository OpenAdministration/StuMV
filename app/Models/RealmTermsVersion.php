<?php

namespace App\Models;

use App\Models\Concerns\RecordsActions;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $realm
 * @property string $content
 */
#[Fillable(['realm', 'content'])]
#[Table(name: 'realm_terms_versions')]
class RealmTermsVersion extends Model
{
    use RecordsActions;

    public static function latestFor(string $realmUid): ?self
    {
        return static::where('realm', $realmUid)->latest('id')->first();
    }

    /** @return HasMany<TermsAcceptance, $this> */
    public function acceptances(): HasMany
    {
        return $this->hasMany(TermsAcceptance::class);
    }

    protected function activityLogName(): string
    {
        return 'realm_terms_version';
    }

    protected function activityLogLabel(): ?string
    {
        return null;
    }
}
