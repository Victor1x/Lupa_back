<?php

use App\Models\{Banco, Conta, Lancamento, User};
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-15 12:00:00', 'America/Sao_Paulo'));
    $this->usuario  = User::factory()->create();
    $this->nubank   = Banco::factory()->create(['slug' => 'nubank']);
    $this->corrente = Conta::factory()->for($this->usuario)->for($this->nubank)->corrente()->create(['saldo' => 100000]);
    $this->poupanca = Conta::factory()->for($this->usuario)->for($this->nubank)->poupanca()->create(['saldo' => 50000]);
});

it('bloqueia sem autenticação', function () {
    $this->deleteJson("/v1/contas/{$this->corrente->id}")->assertUnauthorized();
});

it('apaga (soft delete) e depois responde 404', function () {
    $token = tokenDeUsuario($this->usuario);

    $this->withToken($token)->deleteJson("/v1/contas/{$this->corrente->id}")->assertNoContent();

    $this->assertSoftDeleted($this->corrente);
    $this->withToken($token)->getJson("/v1/contas/{$this->corrente->id}")->assertNotFound();
    $this->withToken($token)->patchJson("/v1/contas/{$this->corrente->id}", ['saldo' => 1])->assertNotFound();
    $this->withToken($token)->deleteJson("/v1/contas/{$this->corrente->id}")->assertNotFound();
});

it('some do painel de saldos e do saldo total do resumo', function () {
    Lancamento::factory()->for($this->usuario)->create(['banco_id' => $this->nubank->id, 'data' => '2026-12-10']);
    $token = tokenDeUsuario($this->usuario);

    $this->withToken($token)->getJson('/v1/painel/saldos')->assertJsonPath('data.total', 150000);
    $this->withToken($token)->getJson('/v1/painel/resumo?mes=2026-12')->assertJsonPath('data.saldo_total', 150000);

    $this->withToken($token)->deleteJson("/v1/contas/{$this->corrente->id}")->assertNoContent();

    $this->withToken($token)->getJson('/v1/painel/saldos')->assertJsonPath('data.total', 50000);
    $this->withToken($token)->getJson('/v1/painel/resumo?mes=2026-12')->assertJsonPath('data.saldo_total', 50000);
});

it('apagar a última conta faz o painel de saldos responder 404', function () {
    $token = tokenDeUsuario($this->usuario);

    $this->withToken($token)->deleteJson("/v1/contas/{$this->corrente->id}")->assertNoContent();
    $this->withToken($token)->deleteJson("/v1/contas/{$this->poupanca->id}")->assertNoContent();

    $this->withToken($token)->getJson('/v1/painel/saldos')->assertNotFound()->assertJsonPath('code', 'CONTAS_NAO_ENCONTRADAS');
});

it('responde 404 para conta de outro usuário, sem apagar', function () {
    $deOutro = Conta::factory()->create();

    $this->withToken(tokenDeUsuario($this->usuario))
        ->deleteJson("/v1/contas/{$deOutro->id}")
        ->assertNotFound()
        ->assertJsonPath('code', 'CONTA_NAO_ENCONTRADA');

    $this->assertNotSoftDeleted($deOutro);
});
