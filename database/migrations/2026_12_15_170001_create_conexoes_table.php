<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Conexão com um banco pela Pluggy (o "item" da Pluggy). */
return new class () extends Migration {
    public function up(): void
    {
        Schema::create('conexoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('pluggy_item_id')->unique();
            $table->unsignedInteger('conector_id');
            $table->string('conector_nome', 120);
            $table->foreignId('banco_id')->nullable()->constrained('bancos')->nullOnDelete();
            $table->string('status', 30);
            $table->string('status_execucao', 60)->nullable();
            $table->string('erro', 255)->nullable();
            $table->timestamp('sincronizado_em')->nullable();
            $table->timestamp('proxima_sincronizacao_em')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conexoes');
    }
};
