<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ties an external identity ("sub" at one provider) to an account. Only a link
 * logs in directly; the email address merely says whom to ask for one.
 *
 * @property string $provider_id added conditionally by the migration, which Larastan cannot read.
 */
#[Fillable([
    'provider_id',
    'external_sub',
    'user_id',
])]
class IdentityProviderLink extends Model
{
    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<RealmIdentityProvider, $this> */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(RealmIdentityProvider::class, 'provider_id');
    }
}
