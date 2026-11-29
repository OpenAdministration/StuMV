<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'user',
    'realm',
    'file_id',
])]
#[Table(name: 'profile_pictures')]
class ProfilePicture extends Model {}
