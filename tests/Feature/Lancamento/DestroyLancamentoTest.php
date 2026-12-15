<?php

use App\Models\{Banco, Cartao, Lancamento, User};
use App\Services\ParcelamentoService;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-15 12:00:00', 'America/Sao_Paulo'));
    $this->usuario    = User::factory()->create();
    $this->lancamento = Lancamento::factory()->create(['user_id' => $this->usuario->id, 'data' => '2026-12-10', 'valor' => 5000]);
});

it('bloqueia sem autenticação', function () {
    $this->deleteJson("/v1/lancamentos/{$this->lancamento->id}")->assertUnauthorized();
    $this->assertNotSoftDeleted($this->lancamento);
});

it('esconde (soft delete) e responde 204', function () {
    $token = tokenDeUsuario($this->usuario);

    $this->withToken($token)->getJson('/v1/painel/resumo?mes=2026-12')->assertJsonPath('data.gastos', 5000);

    $this->withToken($token)->deleteJson("/v1/lancamentos/{$this->lancamento->id}")->assertNoContent();

    $this->assertSoftDeleted($this->lancamento);
    $this->withToken($token)->getJson('/v1/lancamentos')->assertJsonPath('data', []);
    $this->withToken($token)->getJson("/v1/lancamentos/{$this->lancamento->id}")->assertNotFound();
    $this->withToken($token)->getJson('/v1/painel/resumo?mes=2026-12')->assertNotFound();
});

it('responde 404 ao apagar de novo', function () {
    $token = tokenDeUsuario($this->usuario);

    $this->withToken($token)->deleteJson("/v1/lancamentos/{$this->lancamento->id}")->assertNoContent();
    $this->withToken($token)->deleteJson("/v1/lancamentos/{$this->lancamento->id}")
        ->assertNotFound()
        ->assertJsonPath('code', 'LANCAMENTO_NAO_ENCONTRADO');
});

it('responde 404 para lançamento de outro usuário e não apaga', function () {
    $alheio = Lancamento::factory()->create();

    $this->withToken(tokenDeUsuario($this->usuario))->deleteJson("/v1/lancamentos/{$alheio->id}")->assertNotFound();

    $this->assertNotSoftDeleted($alheio);
});

it('responde 422 USE_PARCELAMENTO para uma parcela e não apaga', function () {
    $cartao   = Cartao::factory()->for($this->usuario)->for(Banco::factory())->create();
    $parcelas = app(ParcelamentoService::class)->parcelar([
        'user_id'   => $this->usuario->id, 'banco_id' => $cartao->banco_id, 'cartao_id' => $cartao->id,
        'descricao' => 'Notebook', 'valor' => 300000, 'data' => '2026-12-10',
    ], 3);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->deleteJson("/v1/lancamentos/{$parcelas[0]->id}")
        ->assertUnprocessable()
        ->assertJsonPath('code', 'USE_PARCELAMENTO');

    $this->assertNotSoftDeleted($parcelas[0]);
});
