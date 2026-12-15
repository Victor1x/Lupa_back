<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Os números de cada cartão (físico e virtuais). Todos dividem a fatura, o limite e o fechamento do cartão.
 */
return new class () extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('cartao_finais', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cartao_id')->constrained('cartoes')->cascadeOnDelete();
            $table->char('final', 4);
            $table->boolean('virtual')->default(false);
            $table->string('apelido', 40)->nullable();
            $table->timestamps();

            $table->unique(['cartao_id', 'final']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cartao_finais');
    }
};
