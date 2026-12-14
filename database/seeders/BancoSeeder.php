<?php

namespace Database\Seeders;

use App\Models\Banco;
use Illuminate\Database\Seeder;

final class BancoSeeder extends Seeder
{
    /**
     * Bancos conhecidos pelo Lupa. Para adicionar um banco, inclua uma linha
     * e rode `sail artisan db:seed --class=BancoSeeder`.
     *
     * @var list<array{slug: string, nome: string, cor: string}>
     */
    public const array BANCOS = [
        ['slug' => 'nubank',      'nome' => 'Nubank',       'cor' => '#820ad1'],
        ['slug' => 'c6',          'nome' => 'C6 Bank',      'cor' => '#3a3a3a'],
        ['slug' => 'mercadopago', 'nome' => 'Mercado Pago', 'cor' => '#00a6e0'],
    ];

    public function run(): void
    {
        foreach (self::BANCOS as $banco) {
            Banco::query()->updateOrCreate(
                ['slug' => $banco['slug']],
                ['nome' => $banco['nome'], 'cor' => $banco['cor']],
            );
        }
    }
}
