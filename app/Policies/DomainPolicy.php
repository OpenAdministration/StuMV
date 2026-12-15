<?php

namespace App\Policies;

use App\Ldap\Community;
use App\Models\User;

class DomainPolicy
{
    public function create(User $user, Community $community): bool
    {
        return $user->can('superadmin', User::class)
            || $user->can('admin', $community);
    }

    public function delete(User $user, Community $community): bool
    {
        return $user->can('superadmin', User::class)
            || $user->can('admin', $community);
    }
}
