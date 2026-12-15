<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Faturas fechadas dos cartões, vindas da Pluggy (12.4): o valor e a situação reais, com juros
 * e pagamentos feitos fora do Lupa. Uma por cartão e mês (`competencia` = mês do fechamento).
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::create('faturas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cartao_id')->constrained('cartoes')->cascadeOnDelete();
            $table->uuid('pluggy_bill_id')->unique();
            $table->char('competencia', 7);
            $table->date('fechamento')->nullable();
            $table->date('vencimento');
            $table->unsignedBigInteger('total');
            $table->unsignedBigInteger('minimo')->default(0);
            $table->unsignedBigInteger('encargos')->default(0);
            $table->unsignedBigInteger('pago')->default(0);
            $table->timestamps();

            $table->unique(['cartao_id', 'competencia']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('faturas');
    }
};
