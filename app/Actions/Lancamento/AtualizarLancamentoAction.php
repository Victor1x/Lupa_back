<?php

namespace App\Actions\Lancamento;

use App\DTOs\Lancamento\LancamentoData;
use App\Models\Lancamento;
use App\Services\LancamentoService;

final class AtualizarLancamentoAction
{
    /** Grava o estado final (a competência é recalculada pelo model ao salvar). */
    public function execute(Lancamento $lancamento, LancamentoData $dados): Lancamento
    {
        $lancamento->fill($dados->colunas())->save();

        return $lancamento->load(LancamentoService::RELACOES);
    }
}
