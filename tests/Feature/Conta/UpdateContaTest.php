<?php

use App\Enums\TipoConta;
use App\Models\{Banco, Conta, User};

beforeEach(function () {
    $this->usuario = User::factory()->create();
    $this->nubank  = Banco::factory()->create(['slug' => 'nubank']);
    $this->conta   = Conta::factory()->for($this->usuario)->for($this->nubank)->corrente()->create(['saldo' => 100000]);
});

it('bloqueia sem autenticação', function () {
    $this->patchJson("/v1/contas/{$this->conta->id}", ['saldo' => 1])->assertUnauthorized();
});

it('muda o saldo, inclusive para negativo', function (int $saldo) {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->patchJson("/v1/contas/{$this->conta->id}", ['saldo' => $saldo])
        ->assertOk()
        ->assertJsonPath('data.saldo', $saldo)
        ->assertJsonPath('data.tipo', 'corrente');

    expect($this->conta->fresh()?->saldo)->toBe($saldo);
})->with(['positivo' => 250000, 'negativo' => -30000]);

it('o painel de saldos acompanha', function () {
    $token = tokenDeUsuario($this->usuario);

    $this->withToken($token)->patchJson("/v1/contas/{$this->conta->id}", ['saldo' => 70000])->assertOk();

    $this->withToken($token)->getJson('/v1/painel/saldos')->assertJsonPath('data.total', 70000);
});

it('recusa mudar o banco ou o tipo, e saldo faltando', function (array $corpo, string $campo, string $mensagem) {
    Banco::factory()->create(['slug' => 'c6']);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->patchJson("/v1/contas/{$this->conta->id}", $corpo)
        ->assertUnprocessable()
        ->assertJsonPath("errors.{$campo}.0", $mensagem);

    expect($this->conta->fresh())
        ->banco_id->toBe($this->nubank->id)
        ->tipo->toBe(TipoConta::Corrente)
        ->saldo->toBe(100000);
})->with([
    'banco'     => [['banco' => 'c6', 'saldo' => 1], 'banco', 'O banco da conta não muda: para trocar, apague e cadastre outra.'],
    'tipo'      => [['tipo' => 'poupanca', 'saldo' => 1], 'tipo', 'O tipo da conta não muda: para trocar, apague e cadastre outra.'],
    'sem saldo' => [[], 'saldo', 'O campo saldo é obrigatório.'],
]);

it('responde 404 para conta de outro usuário, sem mudar nada', function () {
    $deOutro = Conta::factory()->create(['saldo' => 5]);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->patchJson("/v1/contas/{$deOutro->id}", ['saldo' => 1, 'tipo' => 'x'])
        ->assertNotFound()
        ->assertJsonPath('code', 'CONTA_NAO_ENCONTRADA');

    expect($deOutro->fresh()?->saldo)->toBe(5);
});
