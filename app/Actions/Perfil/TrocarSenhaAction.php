<?php

namespace App\Actions\Perfil;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class TrocarSenhaAction
{
    /** Grava a senha nova e apaga os outros tokens (sai dos outros aparelhos); o atual continua. */
    public function execute(User $user, string $novaSenha, mixed $tokenAtual): void
    {
        DB::transaction(function () use ($user, $novaSenha, $tokenAtual): void {
            $user->update(['password' => $novaSenha]);
            $user->tokens()->whereKeyNot($tokenAtual)->delete();
        });
    }
}
