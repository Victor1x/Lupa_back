<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Categoria dos gastos de um número de cartão (20): ex.: Uber → Transporte. Definir a categoria
 * muda os gastos já gravados daquele número; os novos da Pluggy entram nela.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('cartao_finais', function (Blueprint $table) {
            $table->foreignId('categoria_id')->nullable()->after('apelido')->constrained('categorias')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('cartao_finais', function (Blueprint $table) {
            $table->dropConstrainedForeignId('categoria_id');
        });
    }
};
