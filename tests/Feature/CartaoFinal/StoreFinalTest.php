<?php

use App\Models\{Cartao, CartaoFinal, User};

beforeEach(function () {
    $this->usuario = User::factory()->create();
    $this->cartao  = Cartao::factory()->for($this->usuario)->create();
    CartaoFinal::factory()->for($this->cartao)->create(['final' => '4821']);
});

it('bloqueia sem autenticação', function () {
    $this->postJson("/v1/cartoes/{$this->cartao->id}/finais", ['final' => '5678'])->assertUnauthorized();
});

it('cadastra o número e responde 201 com o cartão inteiro', function () {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson("/v1/cartoes/{$this->cartao->id}/finais", ['final' => '5678', 'virtual' => true, 'apelido' => 'Uber'])
        ->assertCreated()
        ->assertJsonPath('data.id', $this->cartao->id)
        ->assertJsonCount(2, 'data.finais')
        ->assertJsonPath('data.finais.1.final', '5678')
        ->assertJsonPath('data.finais.1.virtual', true)
        ->assertJsonPath('data.finais.1.apelido', 'Uber');
});

it('sem virtual, o número é físico', function () {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson("/v1/cartoes/{$this->cartao->id}/finais", ['final' => '0001'])
        ->assertCreated()
        ->assertJsonPath('data.finais.0.final', '0001')
        ->assertJsonPath('data.finais.0.virtual', false);
});

it('aceita os mesmos 4 dígitos em outro cartão', function () {
    $outro = Cartao::factory()->for($this->usuario)->create();

    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson("/v1/cartoes/{$outro->id}/finais", ['final' => '4821'])
        ->assertCreated();
});

it('recusa número inválido com 422 em português', function (array $corpo, string $mensagem) {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson("/v1/cartoes/{$this->cartao->id}/finais", $corpo)
        ->assertUnprocessable()
        ->assertJsonPath('errors.final.0', $mensagem);

    expect($this->cartao->finais()->count())->toBe(1);
})->with([
    'sem número'     => [[], 'O campo número do cartão é obrigatório.'],
    '3 dígitos'      => [['final' => '123'], 'O número do cartão precisa ter 4 dígitos.'],
    'com letra'      => [['final' => 'abcd'], 'O número do cartão precisa ter 4 dígitos.'],
    'já existe aqui' => [['final' => '4821'], 'Este cartão já tem este número.'],
]);

it('recusa o 21º número', function () {
    CartaoFinal::factory()->count(19)->for($this->cartao)->sequence(fn ($s) => ['final' => sprintf('%04d', $s->index + 1)])->create();

    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson("/v1/cartoes/{$this->cartao->id}/finais", ['final' => '9999'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.final.0', 'Um cartão pode ter até 20 números.');
});

it('responde 404 para cartão de outro usuário', function () {
    $deOutro = Cartao::factory()->create();

    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson("/v1/cartoes/{$deOutro->id}/finais", ['final' => '5678'])
        ->assertNotFound()
        ->assertJsonPath('code', 'CARTAO_NAO_ENCONTRADO');

    expect($deOutro->finais()->count())->toBe(0);
});
