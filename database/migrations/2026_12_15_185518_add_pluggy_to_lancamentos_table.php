<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lançamentos importados da Pluggy (12.3).
 *
 * - `conexao_id` e `pluggy_transaction_id`: de onde veio (nulos = digitado à mão); o id da
 *   transação mantém a importação idempotente.
 * - `fatura_prevista`: mês da fatura que o banco prevê (`billForecastDate`); quando existe,
 *   é a competência do lançamento (o Open Finance não manda o dia de fechamento).
 * - `removido_no_banco`: o lançamento foi apagado porque sumiu da Pluggy (se voltar, é
 *   restaurado); apagado por você fica `false` e não volta.
 * - `conexoes.lancamentos_importados_em`: a 1ª importação lê 12 meses; as seguintes, 60 dias.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('lancamentos', function (Blueprint $table) {
            $table->foreignId('conexao_id')->nullable()->after('banco_id')->constrained('conexoes')->nullOnDelete();
            $table->uuid('pluggy_transaction_id')->nullable()->unique()->after('conexao_id');
            $table->char('fatura_prevista', 7)->nullable()->after('fatura_competencia');
            $table->boolean('removido_no_banco')->default(false)->after('fatura_prevista');
        });

        Schema::table('conexoes', function (Blueprint $table) {
            $table->timestamp('lancamentos_importados_em')->nullable()->after('proxima_sincronizacao_em');
        });
    }

    public function down(): void
    {
        Schema::table('conexoes', function (Blueprint $table) {
            $table->dropColumn('lancamentos_importados_em');
        });

        Schema::table('lancamentos', function (Blueprint $table) {
            $table->dropUnique(['pluggy_transaction_id']);
            $table->dropConstrainedForeignId('conexao_id');
            $table->dropColumn(['pluggy_transaction_id', 'fatura_prevista', 'removido_no_banco']);
        });
    }
};
