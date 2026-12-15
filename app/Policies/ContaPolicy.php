<?php

namespace App\Policies;

use App\Models\{Conta, User};

/** Só o dono vê, edita e apaga a conta. */
final class ContaPolicy
{
    public function view(User $user, Conta $conta): bool
    {
        return $conta->user_id === $user->id;
    }

    public function update(User $user, Conta $conta): bool
    {
        return $conta->user_id === $user->id;
    }

    public function delete(User $user, Conta $conta): bool
    {
        return $conta->user_id === $user->id;
    }
}
