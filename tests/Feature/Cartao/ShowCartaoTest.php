<?php

use App\Models\{Banco, Cartao, CartaoFinal, User};

beforeEach(function () {
    $this->usuario = User::factory()->create();
    $this->cartao  = Cartao::factory()->for($this->usuario)->for(Banco::factory()->create(['slug' => 'nubank']))->create([
        'nome' => 'Nubank', 'limite' => 900000, 'dia_fechamento' => 28, 'dia_vencimento' => 6,
    ]);
});

it('bloqueia sem autenticação', function () {
    $this->getJson("/v1/cartoes/{$this->cartao->id}")->assertUnauthorized();
});

it('mostra o cartão com os números em ordem', function () {
    $virtual = CartaoFinal::factory()->for($this->cartao)->virtual('Uber')->create(['final' => '5678']);
    $fisico  = CartaoFinal::factory()->for($this->cartao)->create(['final' => '4821']);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson("/v1/cartoes/{$this->cartao->id}")
        ->assertOk()
        ->assertExactJson(['data' => [
            'id'             => $this->cartao->id,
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
        ]]);
});

it('responde 404 para cartão de outro usuário ou inexistente', function (bool $deOutro) {
    $id = $deOutro ? Cartao::factory()->create()->id : 999999;

    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson("/v1/cartoes/{$id}")
        ->assertNotFound()
        ->assertJsonPath('code', 'CARTAO_NAO_ENCONTRADO');
})->with(['de outro usuário' => true, 'inexistente' => false]);
