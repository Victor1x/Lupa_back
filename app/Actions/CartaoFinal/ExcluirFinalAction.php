<?php

namespace App\Actions\CartaoFinal;

use App\Exceptions\Domain\CartaoFinalComLancamentosException;
use App\Models\CartaoFinal;

final class ExcluirFinalAction
{
    /**
     * Apaga de vez o número. Usado em compras visíveis: 409.
     * Lançamentos apagados (guardados) com ele só perdem o número (`nullOnDelete`).
     *
     * @throws CartaoFinalComLancamentosException
     */
    public function execute(CartaoFinal $final): void
    {
        $compras = $final->lancamentos()->count();

        if ($compras > 0) {
            throw new CartaoFinalComLancamentosException($compras);
        }

        $final->delete();
    }
}
