<?php

use App\Models\Lancamento;
use App\Services\ClassificarTransacaoService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Migrations\Migration;

/**
 * Correção 21 (Lupa_back#56): o C6 manda o pagamento da fatura como transação negativa do
 * próprio cartão ("Inclusao de Pagamento Ciclo Corrente"), sem marca da Pluggy, e ele foi
 * gravado como estorno. Apaga (soft delete) esses lançamentos já importados. Lançamento
 * manual (sem `pluggy_transaction_id`) não é tocado.
 */
return new class () extends Migration {
    public function up(): void
    {
        Lancamento::query()
            ->whereNotNull('cartao_id')
            ->whereNotNull('pluggy_transaction_id')
            ->where('valor', '<', 0)
            ->chunkById(500, function (Collection $lancamentos): void {
                foreach ($lancamentos as $lancamento) {
                    if (ClassificarTransacaoService::descricaoDePagamento($lancamento->descricao)) {
                        $lancamento->delete();
                    }
                }
            });
    }

    /** Sem volta automática: os apagados podem ser restaurados pelo `deleted_at`. */
    public function down(): void
    {
    }
};
