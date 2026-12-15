<?php

use App\Models\Banco;
use Illuminate\Support\Facades\DB;

it('bloqueia sem autenticação', function () {
    $this->getJson('/v1/bancos')->assertUnauthorized();
});

it('lista os bancos com id, slug, nome e cor', function () {
    Banco::factory()->count(3)->create();

    $this->withToken(tokenDeUsuario())
        ->getJson('/v1/bancos')
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonStructure(['data' => [['id', 'slug', 'nome', 'cor']]]);
});

it('ordena os bancos por nome', function () {
    Banco::factory()->create(['nome' => 'Zeta']);
    Banco::factory()->create(['nome' => 'Alfa']);
    Banco::factory()->create(['nome' => 'Meio']);

    $this->withToken(tokenDeUsuario())
        ->getJson('/v1/bancos')
        ->assertOk()
        ->assertJsonPath('data.*.nome', ['Alfa', 'Meio', 'Zeta']);
});

it('não expõe as datas de criação e atualização', function () {
    Banco::factory()->create();

    $this->withToken(tokenDeUsuario())
        ->getJson('/v1/bancos')
        ->assertOk()
        ->assertJsonMissingPath('data.0.created_at')
        ->assertJsonMissingPath('data.0.updated_at');
});

it('responde 404 quando não há bancos', function () {
    $this->withToken(tokenDeUsuario())
        ->getJson('/v1/bancos')
        ->assertNotFound()
        ->assertExactJson(['message' => 'Nenhum banco cadastrado.', 'code' => 'BANCOS_NAO_ENCONTRADOS']);
});

it('devolve a mesma lista para usuários diferentes', function () {
    Banco::factory()->count(2)->create();

    $primeiro = $this->withToken(tokenDeUsuario())->getJson('/v1/bancos')->json('data');

    $this->app['auth']->forgetGuards();

    $segundo = $this->withToken(tokenDeUsuario())->getJson('/v1/bancos')->json('data');

    expect($segundo)->toBe($primeiro)->toHaveCount(2);
});

it('lista os bancos com uma única consulta, mesmo com muitos bancos', function () {
    $token = tokenDeUsuario();
    Banco::factory()->count(20)->create();

    DB::flushQueryLog();
    DB::enableQueryLog();

    $this->withToken($token)->getJson('/v1/bancos')->assertOk()->assertJsonCount(20, 'data');

    $consultasEmBancos = collect(DB::getQueryLog())
        ->filter(fn (array $consulta): bool => str_contains($consulta['query'], '"bancos"'));

    expect($consultasEmBancos)->toHaveCount(1);
});
