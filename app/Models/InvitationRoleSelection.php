<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'invitation_id',
    'committee_dn',
    'role_cn',
])]
#[WithoutTimestamps]
class InvitationRoleSelection extends Model {}
