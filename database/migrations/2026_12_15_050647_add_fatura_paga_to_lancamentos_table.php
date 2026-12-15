<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('lancamentos', function (Blueprint $table) {
            $table->foreignId('fatura_cartao_id')->nullable()->after('parcelas')->constrained('cartoes')->restrictOnDelete();
            $table->char('fatura_competencia', 7)->nullable()->after('fatura_cartao_id');

            $table->index(['fatura_cartao_id', 'fatura_competencia']);
        });
    }

    public function down(): void
    {
        Schema::table('lancamentos', function (Blueprint $table) {
            $table->dropForeign(['fatura_cartao_id']);
            $table->dropIndex(['fatura_cartao_id', 'fatura_competencia']);
            $table->dropColumn(['fatura_cartao_id', 'fatura_competencia']);
        });
    }
};
