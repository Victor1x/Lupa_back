<?php

namespace App\Services;

use App\Exceptions\Domain\ContaNaoEncontradaException;
use App\Models\{Conta, User};

final class ContaService
{
    /**
     * A conta do id, se o usuário puder (`view`, `update` ou `delete` da ContaPolicy).
     * Não existe, foi apagada ou é de outro usuário: 404, sem revelar qual dos casos.
     *
     * @throws ContaNaoEncontradaException
     */
    public function doUsuario(User $user, int $id, string $habilidade): Conta
    {
        $conta = Conta::query()->with('banco')->find($id);

        if ($conta === null || $user->cannot($habilidade, $conta)) {
            throw new ContaNaoEncontradaException();
        }

        return $conta;
    }
}
