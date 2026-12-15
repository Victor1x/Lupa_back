<?php

namespace App\Policies;

use App\Models\{Cartao, User};

/** Só o dono vê, edita e apaga o cartão e os números dele. */
final class CartaoPolicy
{
    public function view(User $user, Cartao $cartao): bool
    {
        return $cartao->user_id === $user->id;
    }

    public function update(User $user, Cartao $cartao): bool
    {
        return $cartao->user_id === $user->id;
    }

    public function delete(User $user, Cartao $cartao): bool
    {
        return $cartao->user_id === $user->id;
    }
}
