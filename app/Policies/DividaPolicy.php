<?php

namespace App\Policies;

use App\Models\{Divida, User};

/** Só o dono vê, edita e apaga a dívida. */
final class DividaPolicy
{
    public function view(User $user, Divida $divida): bool
    {
        return $divida->user_id === $user->id;
    }

    public function update(User $user, Divida $divida): bool
    {
        return $divida->user_id === $user->id;
    }

    public function delete(User $user, Divida $divida): bool
    {
        return $divida->user_id === $user->id;
    }
}
