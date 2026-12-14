<?php

namespace App\Policies;

use App\Models\User;

final class UserPolicy
{
    public function create(User $user): bool
    {
        return $user->ehAdmin();
    }
}
