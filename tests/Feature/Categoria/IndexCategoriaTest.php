<?php

use App\Models\User;
use Database\Seeders\CategoriaSeeder;

it('bloqueia sem autenticação', function () {
    $this->getJson('/v1/categorias')->assertUnauthorized();
});

it('lista as categorias por nome', function () {
    $this->seed(CategoriaSeeder::class);

    $resposta = $this->withToken(tokenDeUsuario(User::factory()->create()))
        ->getJson('/v1/categorias')
        ->assertOk()
        ->assertJsonCount(count(CategoriaSeeder::CATEGORIAS), 'data')
        ->assertJsonPath('data.0', ['slug' => 'assinaturas', 'nome' => 'Assinaturas', 'cor' => '#0d9488', 'icone' => '🔁']);

    $nomes = $resposta->json('data.*.nome');
    expect($nomes)->toBe(collect($nomes)->sort(SORT_LOCALE_STRING)->values()->all());
});

it('responde 404 sem nenhuma categoria', function () {
    $this->withToken(tokenDeUsuario(User::factory()->create()))
        ->getJson('/v1/categorias')
        ->assertNotFound()
        ->assertJsonPath('code', 'CATEGORIAS_NAO_ENCONTRADAS');
});
