<?php

use App\Models\Lancamento;
use App\Services\CompetenciaService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Correção 19 (Lupa_back#50): a competência das compras do cartão passou a vir das datas de
 * fechamento das faturas importadas, e não do mês que o banco prevê. Recalcula a de todos os
 * lançamentos de cartão já gravados (inclusive os apagados). Muda só a coluna `competencia`.
 */
return new class () extends Migration {
    public function up(): void
    {
        $competencias = app(CompetenciaService::class);

        Lancamento::withTrashed()
            ->whereNotNull('cartao_id')
            ->with('cartao')
            ->chunkById(500, function (Collection $lancamentos) use ($competencias): void {
                foreach ($lancamentos as $lancamento) {
                    $nova = $competencias->calcular($lancamento->data, $lancamento->cartao);

                    if ($nova !== $lancamento->competencia) {
                        DB::table('lancamentos')->where('id', $lancamento->id)->update(['competencia' => $nova]);
                    }
                }
            });
    }

    /** Sem volta: a regra antiga não é mais calculada. */
    public function down(): void
    {
    }
};
