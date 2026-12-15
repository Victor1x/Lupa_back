<?php

namespace App\Actions\CartaoFinal;

use App\DTOs\Cartao\CartaoFinalData;
use App\Models\CartaoFinal;

final class AtualizarFinalAction
{
    /** Muda só o apelido e/ou se é virtual (PATCH). */
    public function execute(CartaoFinal $final, CartaoFinalData $dados): CartaoFinal
    {
        $final->fill($dados->preenchidos())->save();

        return $final;
    }
}
