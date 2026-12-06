<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'provider_id',
    'external_group',
    'committee_dn',
    'role_cn',
])]
class IdentityProviderRoleMapping extends Model {}
