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
class ProfilePicture extends Model
{
    public static function urlFor(string $username, ?string $realm): ?string
    {
        $picture = static::where('user', $username)->where('realm', $realm)->first();

        return $picture ? asset('storage/avatars/'.$picture->file_id.'.webp') : null;
    }
}
