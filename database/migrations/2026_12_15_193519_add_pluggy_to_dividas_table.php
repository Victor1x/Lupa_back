<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dívidas importadas da Pluggy (12.4): de qual conexão e de qual contrato vieram.
 * Nulos = dívida digitada à mão.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('dividas', function (Blueprint $table) {
            $table->foreignId('conexao_id')->nullable()->after('banco_id')->constrained('conexoes')->nullOnDelete();
            $table->string('pluggy_loan_id', 64)->nullable()->unique()->after('conexao_id');
        });
    }

    public function down(): void
    {
        Schema::table('dividas', function (Blueprint $table) {
            $table->dropUnique(['pluggy_loan_id']);
            $table->dropConstrainedForeignId('conexao_id');
            $table->dropColumn('pluggy_loan_id');
        });
    }
};
