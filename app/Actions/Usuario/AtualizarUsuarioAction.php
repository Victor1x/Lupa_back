<?php

namespace App\Actions\Usuario;

use App\DTOs\Usuario\AtualizarUsuarioData;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class AtualizarUsuarioAction
{
    /**
     * Muda só o enviado. Desativar ou definir senha nova apaga todos os tokens do usuário
     * (ele sai de todos os aparelhos); os dados financeiros ficam.
     */
    public function execute(User $usuario, AtualizarUsuarioData $dados): User
    {
        return DB::transaction(function () use ($usuario, $dados): User {
            if ($dados->name !== null) {
                $usuario->name = $dados->name;
            }

            if ($dados->papel !== null) {
                $usuario->papel = $dados->papel;
            }

            if ($dados->ativo !== null) {
                $usuario->desativado_em = $dados->ativo ? null : ($usuario->desativado_em ?? now());
            }

            if ($dados->password !== null) {
                $usuario->password = $dados->password;
            }

            $usuario->save();

            if ($dados->ativo === false || $dados->password !== null) {
                $usuario->tokens()->delete();
            }

            return $usuario;
        });
    }
}
