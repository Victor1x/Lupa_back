<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A categoria deixa de ser texto livre e passa a apontar para a tabela categorias.
 * A coluna de texto só tinha os dados de demonstração (todos nulos): não há dado a migrar.
 */
return new class () extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('lancamentos', function (Blueprint $table) {
            $table->dropColumn('categoria');
        });

        Schema::table('lancamentos', function (Blueprint $table) {
            $table->foreignId('categoria_id')->nullable()->after('cartao_id')->constrained('categorias')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('lancamentos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('categoria_id');
        });

        Schema::table('lancamentos', function (Blueprint $table) {
            $table->string('categoria', 60)->nullable()->after('meio');
        });
    }
};
