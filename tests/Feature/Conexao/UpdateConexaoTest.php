<?php

use App\Models\{Banco, Conexao, Conta, User};

beforeEach(function () {
    $this->usuario = User::factory()->create();
    $this->c6      = Banco::factory()->create(['slug' => 'c6', 'nome' => 'C6 Bank']);
    $this->outro   = Banco::factory()->create(['slug' => 'meupluggy', 'nome' => 'MeuPluggy']);
    $this->conexao = Conexao::factory()->for($this->usuario)->create(['conector_id' => 200, 'conector_nome' => 'MeuPluggy', 'banco_id' => $this->outro->id]);
});

it('bloqueia sem autenticação', function () {
    $this->patchJson("/v1/conexoes/{$this->conexao->id}", ['banco' => 'c6'])->assertUnauthorized();
});

it('escolhe o banco da conexão e leva os dados junto', function () {
    $conta = Conta::factory()->for($this->usuario)->create(['banco_id' => $this->outro->id, 'conexao_id' => $this->conexao->id, 'pluggy_account_id' => 'conta-1']);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->patchJson("/v1/conexoes/{$this->conexao->id}", ['banco' => 'c6'])
        ->assertOk()
        ->assertJsonPath('data.banco', 'c6');

    expect($conta->fresh()->banco_id)->toBe($this->c6->id)
        ->and(Banco::query()->whereKey($this->outro->id)->exists())->toBeFalse();
});

it('valida o banco em português', function (array $corpo, string $mensagem) {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->patchJson("/v1/conexoes/{$this->conexao->id}", $corpo)
        ->assertUnprocessable()
        ->assertJsonPath('errors.banco.0', $mensagem);
})->with([
    'sem banco'        => [[], 'O campo banco é obrigatório.'],
    'banco que não há' => [['banco' => 'inexistente'], 'O banco selecionado é inválido.'],
]);

it('conexão de outro usuário → 404', function () {
    $this->withToken(tokenDeUsuario(User::factory()->create()))
        ->patchJson("/v1/conexoes/{$this->conexao->id}", ['banco' => 'c6'])
        ->assertNotFound();

    expect($this->conexao->fresh()->banco_id)->toBe($this->outro->id);
});
