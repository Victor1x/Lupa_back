<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('dividas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('banco_id')->constrained()->restrictOnDelete();
            $table->string('descricao', 80);
            $table->unsignedBigInteger('total');
            $table->unsignedBigInteger('restante');
            $table->unsignedBigInteger('parcela');
            $table->unsignedSmallInteger('parcelas_restantes');
            $table->unsignedTinyInteger('dia_vencimento');
            $table->timestamps();

            $table->unique(['user_id', 'descricao']);
            $table->index(['user_id', 'banco_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dividas');
    }
};
