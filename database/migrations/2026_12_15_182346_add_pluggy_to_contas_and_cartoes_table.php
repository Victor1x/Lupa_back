<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contas e cartões importados da Pluggy (12.2): a conexão de onde vieram e o id da conta na
 * Pluggy (mantém a importação idempotente). Os dois nulos = cadastrado à mão. No cartão,
 * marca se cada dia veio do banco (aí o PATCH recusa; se não veio, continua editável).
 */
return new class () extends Migration {
    public function up(): void
    {
        foreach (['contas', 'cartoes'] as $tabela) {
            Schema::table($tabela, function (Blueprint $table) {
                $table->foreignId('conexao_id')->nullable()->after('banco_id')->constrained('conexoes')->nullOnDelete();
                $table->uuid('pluggy_account_id')->nullable()->unique()->after('conexao_id');
            });
        }

        Schema::table('cartoes', function (Blueprint $table) {
            $table->boolean('fechamento_do_banco')->default(false)->after('dia_vencimento');
            $table->boolean('vencimento_do_banco')->default(false)->after('fechamento_do_banco');
        });
    }

    public function down(): void
    {
        Schema::table('cartoes', function (Blueprint $table) {
            $table->dropColumn(['fechamento_do_banco', 'vencimento_do_banco']);
        });

        foreach (['contas', 'cartoes'] as $tabela) {
            Schema::table($tabela, function (Blueprint $table) {
                $table->dropUnique(['pluggy_account_id']);
                $table->dropConstrainedForeignId('conexao_id');
                $table->dropColumn('pluggy_account_id');
            });
        }
    }
};
