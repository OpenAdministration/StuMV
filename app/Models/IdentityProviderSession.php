<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Correlates a Laravel session with the external identity provider "sub"
 * and "sid" claims it was established under - the only way an inbound OIDC
 * back-channel logout_token (which identifies the user by those claims,
 * never by our own session id) can be mapped back to the StuMV session(s)
 * that need ending. See OidcLoginController::backChannelLogout().
 */
#[Fillable([
    'provider_id',
    'external_sub',
    'external_sid',
    'session_id',
])]
class IdentityProviderSession extends Model
{
    /** @return BelongsTo<RealmIdentityProvider, $this> */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(RealmIdentityProvider::class, 'provider_id');
    }
}
