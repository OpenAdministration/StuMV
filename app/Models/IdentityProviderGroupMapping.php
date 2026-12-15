<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'provider_id',
    'external_group',
    'group_dn',
])]
class IdentityProviderGroupMapping extends Model {}
