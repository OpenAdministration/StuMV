<?php

namespace App\Models;

use App\Enums\TwoFactorMode;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $realm
 * @property TwoFactorMode $two_factor_mode
 */
#[Fillable(['realm', 'two_factor_mode'])]
#[Table(name: 'realm_security_settings')]
class RealmSecuritySetting extends Model
{
    public static function forRealm(string $realmUid): ?self
    {
        return static::where('realm', $realmUid)->first();
    }

    public static function twoFactorModeFor(?string $realmUid): TwoFactorMode
    {
        if ($realmUid === null) {
            return TwoFactorMode::Optional;
        }

        return self::forRealm($realmUid)->two_factor_mode ?? TwoFactorMode::Optional;
    }

    #[\Override]
    protected function casts(): array
    {
        return [
            'two_factor_mode' => TwoFactorMode::class,
        ];
    }
}
