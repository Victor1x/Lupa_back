<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Uma linha por fatura (conta de crédito), com limite único.
     * Os números físico/virtuais ficam para a tabela cartao_finais (etapa de cartões).
     */
    public function up(): void
    {
        Schema::create('cartoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('banco_id')->constrained()->restrictOnDelete();
            $table->string('nome', 60);
            $table->unsignedBigInteger('limite');
            $table->unsignedTinyInteger('dia_fechamento');
            $table->unsignedTinyInteger('dia_vencimento');
            $table->timestamps();

            $table->unique(['user_id', 'banco_id', 'nome']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cartoes');
    }
};
