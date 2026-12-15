<?php

namespace App\Actions\Lancamento;

use App\Exceptions\Domain\UseParcelamentoException;
use App\Models\Lancamento;

final class ExcluirLancamentoAction
{
    /**
     * Soft delete. Parcela não é apagada sozinha: a compra inteira é apagada em /v1/parcelamentos.
     *
     * @throws UseParcelamentoException
     */
    public function execute(Lancamento $lancamento): void
    {
        if ($lancamento->parcelamento !== null) {
            throw new UseParcelamentoException($lancamento->parcelamento);
        }

        $lancamento->delete();
    }
}
