<?php

namespace Database\Seeders;

use App\Models\Categoria;
use Illuminate\Database\Seeder;

final class CategoriaSeeder extends Seeder
{
    /**
     * Categorias de gasto do Lupa (lista fixa, igual para todos os usuários).
     * Para adicionar uma, inclua uma linha e rode `sail artisan db:seed --class=CategoriaSeeder`.
     *
     * @var list<array{slug: string, nome: string, cor: string, icone: string}>
     */
    public const array CATEGORIAS = [
        ['slug' => 'mercado',      'nome' => 'Mercado',      'cor' => '#16a34a', 'icone' => '🛒'],
        ['slug' => 'restaurantes', 'nome' => 'Restaurantes', 'cor' => '#ea580c', 'icone' => '🍽️'],
        ['slug' => 'transporte',   'nome' => 'Transporte',   'cor' => '#2563eb', 'icone' => '🚗'],
        ['slug' => 'saude',        'nome' => 'Saúde',        'cor' => '#dc2626', 'icone' => '💊'],
        ['slug' => 'compras',      'nome' => 'Compras',      'cor' => '#9333ea', 'icone' => '🛍️'],
        ['slug' => 'moradia',      'nome' => 'Moradia',      'cor' => '#0891b2', 'icone' => '🏠'],
        ['slug' => 'lazer',        'nome' => 'Lazer',        'cor' => '#db2777', 'icone' => '🎉'],
        ['slug' => 'educacao',     'nome' => 'Educação',     'cor' => '#4f46e5', 'icone' => '📚'],
        ['slug' => 'assinaturas',  'nome' => 'Assinaturas',  'cor' => '#0d9488', 'icone' => '🔁'],
        ['slug' => 'outros',       'nome' => 'Outros',       'cor' => '#6b7280', 'icone' => '📦'],
    ];

    public function run(): void
    {
        foreach (self::CATEGORIAS as $categoria) {
            Categoria::query()->updateOrCreate(
                ['slug' => $categoria['slug']],
                ['nome' => $categoria['nome'], 'cor' => $categoria['cor'], 'icone' => $categoria['icone']],
            );
        }
    }
}
