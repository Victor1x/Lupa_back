<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Investimentos importados da Pluggy (12.6): renda fixa, fundos, ações, ETF, COE e previdência.
 * Valores em centavos; vazio fica vazio (o banco nem sempre manda aplicado e rendimento).
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::create('investimentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('banco_id')->constrained()->restrictOnDelete();
            $table->foreignId('conexao_id')->nullable()->constrained('conexoes')->nullOnDelete();
            $table->uuid('pluggy_investment_id')->nullable()->unique();
            $table->string('nome', 160);
            $table->string('tipo', 20);
            $table->string('subtipo', 40)->nullable();
            $table->string('codigo', 40)->nullable();
            $table->bigInteger('saldo');
            $table->bigInteger('valor_aplicado')->nullable();
            $table->bigInteger('rendimento')->nullable();
            $table->bigInteger('disponivel_resgate')->nullable();
            $table->bigInteger('impostos')->nullable();
            $table->string('indexador', 20)->nullable();
            $table->decimal('taxa', 8, 4)->nullable();
            $table->decimal('taxa_fixa_anual', 8, 4)->nullable();
            $table->decimal('rentabilidade_12m', 8, 4)->nullable();
            $table->date('vencimento')->nullable();
            $table->date('data_aplicacao')->nullable();
            $table->string('situacao', 12);
            $table->string('instituicao', 120)->nullable();
            $table->date('cotado_em')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'banco_id']);
            $table->index(['user_id', 'tipo']);
            $table->index(['user_id', 'situacao']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('investimentos');
    }
};
