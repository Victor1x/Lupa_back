<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Correção 18 (Lupa_back#48): o uuid das compras parceladas passou a usar só os 17 primeiros
 * caracteres da descrição. Zerar a data da última importação faz a próxima sincronização reler
 * os 12 meses, como na primeira, e gravar o uuid novo nas parcelas que já estavam no Lupa.
 * Não apaga nada: a importação atualiza cada parcela pelo `pluggy_transaction_id`.
 */
return new class () extends Migration {
    public function up(): void
    {
        DB::table('conexoes')->update(['lancamentos_importados_em' => null]);
    }

    /** Sem volta: a releitura só atualiza o que a Pluggy devolve. */
    public function down(): void
    {
    }
};
