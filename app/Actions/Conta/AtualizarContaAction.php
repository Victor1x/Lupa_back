<?php

namespace App\Actions\Conta;

use App\DTOs\Conta\ContaData;
use App\Models\Conta;

final class AtualizarContaAction
{
    /** Muda o saldo (PATCH). */
    public function execute(Conta $conta, ContaData $dados): Conta
    {
        $conta->fill($dados->preenchidos())->save();

        return $conta;
    }
}
