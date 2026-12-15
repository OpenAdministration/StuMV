<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutIncrementing;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;

/**
 * DB anchor of a Community (which lives in LDAP), so realm-scoped rows can
 * reference it with a foreign key and vanish with it.
 *
 * @property string $uid
 */
#[Fillable(['uid'])]
#[WithoutIncrementing]
#[WithoutTimestamps]
class Realm extends Model
{
    protected $primaryKey = 'uid';

    protected $keyType = 'string';

    public static function ensure(string $uid): void
    {
        static::query()->insertOrIgnore(['uid' => $uid]);
    }
}
