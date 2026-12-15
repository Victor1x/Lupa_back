<?php

namespace App\Services;

use App\Exceptions\Domain\UsuarioNaoEncontradoException;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

final class UsuarioService
{
    /**
     * O usuário do id, para o admin (`view` ou `update` da UserPolicy).
     * Quem não é admin: 403 (antes de saber se o usuário existe). Não existe: 404.
     *
     * @throws AuthorizationException
     * @throws UsuarioNaoEncontradoException
     */
    public function paraAdmin(User $admin, int $id, string $habilidade): User
    {
        if ($admin->cannot('viewAny', User::class)) {
            throw new AuthorizationException();
        }

        $usuario = User::query()->find($id);

        if ($usuario === null) {
            throw new UsuarioNaoEncontradoException();
        }

        if ($admin->cannot($habilidade, $usuario)) {
            throw new AuthorizationException();
        }

        return $usuario;
    }
}
