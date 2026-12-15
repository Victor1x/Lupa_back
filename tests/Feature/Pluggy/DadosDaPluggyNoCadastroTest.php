<?php

use App\Models\{Banco, Cartao, Conexao, Conta, User};
use Illuminate\Support\Str;

beforeEach(function () {
    $this->usuario = User::factory()->create();
    $this->banco   = Banco::factory()->create(['slug' => 'nubank']);
    $this->conexao = Conexao::factory()->for($this->usuario)->create(['banco_id' => $this->banco->id]);
    $this->token   = tokenDeUsuario($this->usuario);
});

function daPluggy(Conexao $conexao): array
{
    return ['conexao_id' => $conexao->id, 'pluggy_account_id' => (string) Str::uuid()];
}

it('conta da Pluggy: o saldo é recusado; a resposta diz a origem', function () {
    $conta = Conta::factory()->for($this->usuario)->for($this->banco)->create(daPluggy($this->conexao));

    $this->withToken($this->token)->patchJson("/v1/contas/{$conta->id}", ['saldo' => 100])
        ->assertUnprocessable()
        ->assertJsonPath('errors.saldo.0', 'O saldo vem do banco: atualize pela conexão.');

    $this->withToken($this->token)->getJson("/v1/contas/{$conta->id}")
        ->assertJsonPath('data.origem', 'pluggy')
        ->assertJsonPath('data.conexao_id', $this->conexao->id);
});

it('conta manual continua editável e com origem manual', function () {
    $conta = Conta::factory()->for($this->usuario)->for($this->banco)->create();

    $this->withToken($this->token)->patchJson("/v1/contas/{$conta->id}", ['saldo' => 100])
        ->assertOk()
        ->assertJsonPath('data.saldo', 100)
        ->assertJsonPath('data.origem', 'manual');
});

it('cartão da Pluggy: limite sempre recusado; dia recusado só quando veio do banco', function (array $corpo, ?string $erro) {
    $cartao = Cartao::factory()->for($this->usuario)->for($this->banco)->create([
        ...daPluggy($this->conexao), 'dia_fechamento' => 1, 'dia_vencimento' => 12,
        'fechamento_do_banco'                         => false, 'vencimento_do_banco' => true,
    ]);

    $resposta = $this->withToken($this->token)->patchJson("/v1/cartoes/{$cartao->id}", $corpo);

    $erro === null
        ? $resposta->assertOk()
        : $resposta->assertUnprocessable()->assertJsonPath('errors.' . array_key_first($corpo) . '.0', $erro);
})->with([
    'limite'                  => [['limite' => 1], 'O limite vem do banco: atualize pela conexão.'],
    'vencimento do banco'     => [['dia_vencimento' => 20], 'O dia de vencimento vem do banco: atualize pela conexão.'],
    'fechamento que não veio' => [['dia_fechamento' => 28], null],
    'nome'                    => [['nome' => 'Roxinho'], null],
]);

it('cartão da Pluggy mostra a origem e quais dias vieram do banco', function () {
    $cartao = Cartao::factory()->for($this->usuario)->for($this->banco)->create([...daPluggy($this->conexao), 'vencimento_do_banco' => true]);

    $this->withToken($this->token)->getJson("/v1/cartoes/{$cartao->id}")
        ->assertJsonPath('data.origem', 'pluggy')
        ->assertJsonPath('data.conexao_id', $this->conexao->id)
        ->assertJsonPath('data.dias_do_banco', ['fechamento' => false, 'vencimento' => true]);
});

it('cartão manual continua com limite e dias editáveis', function () {
    $cartao = Cartao::factory()->for($this->usuario)->for($this->banco)->create(['dia_fechamento' => 28, 'dia_vencimento' => 6]);

    $this->withToken($this->token)->patchJson("/v1/cartoes/{$cartao->id}", ['limite' => 1, 'dia_vencimento' => 10])->assertOk();
});
