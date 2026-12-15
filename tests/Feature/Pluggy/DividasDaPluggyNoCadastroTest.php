<?php

use App\Models\{Banco, Conexao, Divida, User};
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-15 12:00:00', 'America/Sao_Paulo'));
    $this->usuario = User::factory()->create();
    $this->nubank  = Banco::factory()->create(['slug' => 'nubank']);
    $this->conexao = Conexao::factory()->for($this->usuario)->create(['banco_id' => $this->nubank->id]);
    $this->doBanco = Divida::factory()->for($this->usuario)->create([
        'banco_id'  => $this->nubank->id, 'conexao_id' => $this->conexao->id, 'pluggy_loan_id' => 'contrato-1',
        'descricao' => 'Crédito Pessoal', 'total' => 2500000, 'restante' => 2235075, 'parcela' => 88042, 'parcelas_restantes' => 32,
    ]);
    $this->token = tokenDeUsuario($this->usuario);
});

it('mostra a origem e a conexão', function () {
    $manual = Divida::factory()->for($this->usuario)->create(['banco_id' => $this->nubank->id]);

    $this->withToken($this->token)->getJson("/v1/dividas/{$this->doBanco->id}")
        ->assertOk()->assertJsonPath('data.origem', 'pluggy')->assertJsonPath('data.conexao_id', $this->conexao->id);
    $this->withToken($this->token)->getJson("/v1/dividas/{$manual->id}")
        ->assertOk()->assertJsonPath('data.origem', 'manual')->assertJsonPath('data.conexao_id', null);
});

it('recusa mudar o que vem do banco', function (string $campo, mixed $valor) {
    $this->withToken($this->token)
        ->patchJson("/v1/dividas/{$this->doBanco->id}", [$campo => $valor])
        ->assertUnprocessable()
        ->assertJsonPath("errors.{$campo}.0", 'Vem do banco: atualize pela conexão.');

    expect($this->doBanco->fresh()->restante)->toBe(2235075);
})->with([
    'total'              => ['total', 3000000],
    'restante'           => ['restante', 0],
    'parcela'            => ['parcela', 1],
    'parcelas restantes' => ['parcelas_restantes', 1],
    'dia de vencimento'  => ['dia_vencimento', 5],
    'banco'              => ['banco', 'nubank'],
]);

it('deixa renomear a dívida da Pluggy', function () {
    $this->withToken($this->token)
        ->patchJson("/v1/dividas/{$this->doBanco->id}", ['descricao' => 'Empréstimo do carro'])
        ->assertOk()->assertJsonPath('data.descricao', 'Empréstimo do carro');
});

it('a dívida manual continua editável', function () {
    $manual = Divida::factory()->for($this->usuario)->create(['banco_id' => $this->nubank->id, 'total' => 100000, 'restante' => 50000, 'parcelas_restantes' => 5]);

    $this->withToken($this->token)->patchJson("/v1/dividas/{$manual->id}", ['restante' => 40000])->assertOk();
});

it('deixa apagar a dívida da Pluggy', function () {
    $this->withToken($this->token)->deleteJson("/v1/dividas/{$this->doBanco->id}")->assertNoContent();

    expect($this->doBanco->fresh()->trashed())->toBeTrue();
});
