<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('lancamentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('banco_id')->constrained()->restrictOnDelete();
            $table->foreignId('cartao_id')->nullable()->constrained('cartoes')->restrictOnDelete();
            $table->string('natureza', 30);
            $table->string('meio', 20);
            $table->string('categoria', 60)->nullable();
            $table->string('descricao', 150);
            $table->bigInteger('valor');
            $table->date('data');
            $table->time('hora')->nullable();
            $table->char('competencia', 7);
            $table->timestamps();

            $table->index(['user_id', 'competencia']);
            $table->index(['user_id', 'banco_id', 'competencia']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lancamentos');
    }
};
