<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Soft delete nos lançamentos: o apagado fica guardado e some da lista e do painel. */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('lancamentos', function (Blueprint $table) {
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('lancamentos', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};
