<?php

namespace App\Services;

use App\Exceptions\Domain\{CartaoFinalNaoEncontradoException, CartaoNaoEncontradoException};
use App\Models\{Cartao, CartaoFinal, User};

final class CartaoService
{
    /**
     * O cartão do id, se o usuário puder (`view`, `update` ou `delete` da CartaoPolicy).
     * Não existe ou é de outro usuário: 404, sem revelar qual dos casos.
     *
     * @throws CartaoNaoEncontradoException
     */
    public function doUsuario(User $user, int $id, string $habilidade): Cartao
    {
        $cartao = Cartao::query()->find($id);

        if ($cartao === null || $user->cannot($habilidade, $cartao)) {
            throw new CartaoNaoEncontradoException();
        }

        return $cartao;
    }

    /**
     * O número do id, se for deste cartão.
     *
     * @throws CartaoFinalNaoEncontradoException
     */
    public function finalDoCartao(Cartao $cartao, int $id): CartaoFinal
    {
        return $cartao->finais()->find($id) ?? throw new CartaoFinalNaoEncontradoException();
    }

    /** O cartão com o banco e os números, pronto para o CartaoResource. */
    public function paraResposta(Cartao $cartao): Cartao
    {
        return $cartao->load(['banco', 'finais.categoria']);
    }
}
