<?php

namespace Database\Seeders;

use App\Enums\TipoConta;
use App\Models\{Banco, Conta, User};
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Dados de demonstração para desenvolvimento (iguais ao mock do front).
 * Não é chamado pelo DatabaseSeeder: rode com `sail artisan db:seed --class=DemoSeeder`.
 */
final class DemoSeeder extends Seeder
{
    /** @var list<array{banco: string, tipo: TipoConta, saldo: int}> */
    public const array CONTAS = [
        ['banco' => 'nubank',      'tipo' => TipoConta::Corrente, 'saldo' => 412390],
        ['banco' => 'nubank',      'tipo' => TipoConta::Poupanca, 'saldo' => 1250000],
        ['banco' => 'c6',          'tipo' => TipoConta::Corrente, 'saldo' => 98712],
        ['banco' => 'mercadopago', 'tipo' => TipoConta::Corrente, 'saldo' => 23455],
        ['banco' => 'mercadopago', 'tipo' => TipoConta::Poupanca, 'saldo' => 310000],
    ];

    public function run(): void
    {
        $this->call(BancoSeeder::class);

        $username = Str::lower(trim((string) config('auth.admin.username')));
        $admin    = User::query()->where('username', $username)->first();

        if ($admin === null) {
            $this->command?->warn('Admin não encontrado: rode o AdminSeeder antes. Nenhuma conta criada.');

            return;
        }

        $bancos = Banco::query()->pluck('id', 'slug');

        foreach (self::CONTAS as $conta) {
            Conta::query()->updateOrCreate(
                ['user_id' => $admin->id, 'banco_id' => $bancos[$conta['banco']], 'tipo' => $conta['tipo']],
                ['saldo' => $conta['saldo']],
            );
        }
    }
}
