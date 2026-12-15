<?php

use App\Models\{Categoria, Lancamento};
use Database\Seeders\CategoriaSeeder;
use Illuminate\Database\QueryException;

it('cria as categorias iniciais', function () {
    $this->seed(CategoriaSeeder::class);

    expect(Categoria::query()->orderBy('slug')->pluck('slug')->all())
        ->toBe(['assinaturas', 'compras', 'educacao', 'lazer', 'mercado', 'moradia', 'outros', 'restaurantes', 'saude', 'transporte']);
});

it('não duplica ao rodar duas vezes', function () {
    $this->seed(CategoriaSeeder::class);
    $this->seed(CategoriaSeeder::class);

    expect(Categoria::query()->count())->toBe(count(CategoriaSeeder::CATEGORIAS));
});

it('atualiza nome, cor e ícone de uma categoria que já existe', function () {
    Categoria::factory()->create(['slug' => 'mercado', 'nome' => 'Antigo', 'cor' => '#000000', 'icone' => 'x']);

    $this->seed(CategoriaSeeder::class);

    $mercado = Categoria::query()->where('slug', 'mercado')->firstOrFail();

    expect($mercado->nome)->toBe('Mercado')
        ->and($mercado->cor)->toBe('#16a34a')
        ->and($mercado->icone)->toBe('🛒');
});

it('usa slugs, cores e ícones válidos', function () {
    foreach (CategoriaSeeder::CATEGORIAS as $categoria) {
        expect($categoria['slug'])->toMatch('/^[a-z0-9-]+$/')
            ->and($categoria['cor'])->toMatch('/^#[0-9a-f]{6}$/i')
            ->and(strlen($categoria['icone']))->toBeLessThanOrEqual(8)
            ->and(mb_strlen($categoria['nome']))->toBeLessThanOrEqual(60);
    }
});

it('não aceita slug repetido', function () {
    Categoria::factory()->create(['slug' => 'mercado']);
    Categoria::factory()->create(['slug' => 'mercado']);
})->throws(QueryException::class);

it('não apaga categoria com lançamento', function () {
    $categoria = Categoria::factory()->create();
    Lancamento::factory()->daCategoria($categoria)->create();

    $categoria->delete();
})->throws(QueryException::class);
