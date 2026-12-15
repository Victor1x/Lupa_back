<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Soft delete nas dívidas. A descrição única deixa de ser do banco (impediria reusar o nome
 * de uma dívida apagada) e passa a ser da validação, só entre as não apagadas.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('dividas', function (Blueprint $table) {
            $table->softDeletes();
            $table->index(['user_id', 'descricao']);
        });

        Schema::table('dividas', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'descricao']);
        });
    }

    public function down(): void
    {
        Schema::table('dividas', function (Blueprint $table) {
            $table->unique(['user_id', 'descricao']);
        });

        Schema::table('dividas', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'descricao']);
            $table->dropSoftDeletes();
        });
    }
};
