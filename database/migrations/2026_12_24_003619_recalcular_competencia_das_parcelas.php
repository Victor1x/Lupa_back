<?php

use App\Models\Lancamento;
use App\Services\CompetenciaService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Correção 22 (Lupa_back#58): a parcela no dia do fechamento cuja seguinte já cai na fatura
 * seguinte fica na fatura que fecha (a mesma compra nunca tem duas parcelas na mesma fatura).
 * Recalcula a competência das parcelas de cartão já gravadas. Muda só a coluna `competencia`.
 */
return new class () extends Migration {
    public function up(): void
    {
        $competencias = app(CompetenciaService::class);

        Lancamento::query()
            ->whereNotNull('cartao_id')
            ->whereNotNull('parcelamento')
            ->with('cartao')
            ->chunkById(500, function (Collection $parcelas) use ($competencias): void {
                foreach ($parcelas as $parcela) {
                    $nova = $competencias->doLancamento($parcela);

                    if ($nova !== $parcela->competencia) {
                        DB::table('lancamentos')->where('id', $parcela->id)->update(['competencia' => $nova]);
                    }
                }
            });
    }

    /** Sem volta: a regra antiga não é mais calculada. */
    public function down(): void
    {
    }
};
