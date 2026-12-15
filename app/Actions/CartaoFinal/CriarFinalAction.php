<?php

namespace App\Actions\CartaoFinal;

use App\DTOs\Cartao\CartaoFinalData;
use App\Models\{Cartao, CartaoFinal};

final class CriarFinalAction
{
    public function execute(Cartao $cartao, CartaoFinalData $dados): CartaoFinal
    {
        return $cartao->finais()->create($dados->preenchidos());
    }
}
