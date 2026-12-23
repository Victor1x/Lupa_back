<?php

use App\Models\{Banco, Cartao, CartaoFinal, User};

it('bloqueia sem autenticação', function () {
    $this->getJson('/v1/cartoes')->assertUnauthorized();
});

it('lista só os cartões do usuário, com os números', function () {
    $usuario = User::factory()->create();
    $cartao  = Cartao::factory()->for($usuario)->for(Banco::factory()->create(['slug' => 'nubank']))->create([
        'nome' => 'Nubank', 'limite' => 900000, 'dia_fechamento' => 28, 'dia_vencimento' => 6,
    ]);
    $virtual = CartaoFinal::factory()->for($cartao)->virtual('Uber')->create(['final' => '5678']);
    $fisico  = CartaoFinal::factory()->for($cartao)->create(['final' => '4821']);
    Cartao::factory()->create(['nome' => 'De outro']);

    $this->withToken(tokenDeUsuario($usuario))
        ->getJson('/v1/cartoes')
        ->assertOk()
        ->assertExactJson(['data' => [[
            'id'             => $cartao->id,
            'nome'           => 'Nubank',
            'banco'          => 'nubank',
            'limite'         => 900000,
            'dia_fechamento' => 28,
            'dia_vencimento' => 6,
            'origem'         => 'manual',
            'conexao_id'     => null,
            'dias_do_banco'  => ['fechamento' => false, 'vencimento' => false],
            'finais'         => [
                ['id' => $fisico->id, 'final' => '4821', 'virtual' => false, 'apelido' => null, 'categoria' => null],
                ['id' => $virtual->id, 'final' => '5678', 'virtual' => true, 'apelido' => 'Uber', 'categoria' => null],
            ],
        ]]]);
});

it('responde 200 com lista vazia', function () {
    $this->withToken(tokenDeUsuario(User::factory()->create()))
        ->getJson('/v1/cartoes')
        ->assertOk()
        ->assertJsonPath('data', []);
});
