<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('lancamentos', function (Blueprint $table) {
            $table->uuid('parcelamento')->nullable()->after('categoria_id');
            $table->unsignedTinyInteger('parcela')->nullable()->after('parcelamento');
            $table->unsignedTinyInteger('parcelas')->nullable()->after('parcela');

            $table->index('parcelamento');
        });
    }

    public function down(): void
    {
        Schema::table('lancamentos', function (Blueprint $table) {
            $table->dropIndex(['parcelamento']);
            $table->dropColumn(['parcelamento', 'parcela', 'parcelas']);
        });
    }
};
