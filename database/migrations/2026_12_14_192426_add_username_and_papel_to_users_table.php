<?php

use App\Enums\Papel;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Support\Str;

return new class () extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1) username entra como nullable: com linhas na tabela, não dá para
        //    adicionar coluna NOT NULL sem default
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 50)->nullable()->unique()->after('id');
            $table->string('papel')->default(Papel::Usuario->value)->after('password');
            $table->string('email')->nullable()->change();
        });

        // 2) usuários que já existiam ganham um username (parte antes do @ + id)
        DB::table('users')->whereNull('username')->orderBy('id')->each(function (object $user) {
            DB::table('users')->where('id', $user->id)->update([
                'username' => Str::lower(Str::before((string) $user->email, '@')) . $user->id,
            ]);
        });

        // 3) agora sim, username obrigatório
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 50)->nullable(false)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // email volta a ser NOT NULL: quem foi cadastrado sem e-mail ganha um
        // provisório (username@lupa.invalid), senão o change() falha
        DB::table('users')->whereNull('email')->orderBy('id')->each(function (object $user) {
            DB::table('users')->where('id', $user->id)->update([
                'email' => $user->username . '@lupa.invalid',
            ]);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable(false)->change();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropColumn(['username', 'papel']);
        });
    }
};
