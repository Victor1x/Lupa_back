<?php

namespace App\Policies;

use App\Models\{Conexao, User};

/** Só o dono vê, sincroniza e desconecta a conexão. */
final class ConexaoPolicy
{
    public function view(User $user, Conexao $conexao): bool
    {
        return $conexao->user_id === $user->id;
    }

    public function update(User $user, Conexao $conexao): bool
    {
        return $conexao->user_id === $user->id;
    }

    public function delete(User $user, Conexao $conexao): bool
    {
        return $conexao->user_id === $user->id;
    }
}
