<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Soft delete nas contas. A trava única (user_id, banco_id, tipo) vira índice comum,
 * para poder recriar uma conta apagada; "uma de cada tipo por banco" passa a ser
 * conferida na validação, só entre as contas não apagadas.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('contas', function (Blueprint $table) {
            $table->softDeletes();
            $table->index(['user_id', 'banco_id', 'tipo']);
        });

        Schema::table('contas', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'banco_id', 'tipo']);
        });
    }

    public function down(): void
    {
        Schema::table('contas', function (Blueprint $table) {
            $table->unique(['user_id', 'banco_id', 'tipo']);
        });

        Schema::table('contas', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'banco_id', 'tipo']);
            $table->dropSoftDeletes();
        });
    }
};
