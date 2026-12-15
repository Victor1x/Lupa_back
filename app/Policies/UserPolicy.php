<?php

namespace App\Policies;

use App\Models\User;

final class UserPolicy
{
    public function create(User $user): bool
    {
        return $user->ehAdmin();
    }

    public function viewAny(User $user): bool
    {
        return $user->ehAdmin();
    }

    public function view(User $user, User $usuario): bool
    {
        return $user->ehAdmin();
    }

    public function update(User $user, User $usuario): bool
    {
        return $user->ehAdmin();
    }
}
