<?php

namespace App\Policies;

use App\Models\{Lancamento, User};

/** Só o dono vê, edita e apaga o lançamento. */
final class LancamentoPolicy
{
    public function view(User $user, Lancamento $lancamento): bool
    {
        return $lancamento->user_id === $user->id;
    }

    public function update(User $user, Lancamento $lancamento): bool
    {
        return $lancamento->user_id === $user->id;
    }

    public function delete(User $user, Lancamento $lancamento): bool
    {
        return $lancamento->user_id === $user->id;
    }
}
