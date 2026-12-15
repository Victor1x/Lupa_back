<?php

use App\Models\{Banco, Cartao, Lancamento, User};
use App\Services\ParcelamentoService;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-15 12:00:00', 'America/Sao_Paulo'));
    $this->usuario  = User::factory()->create();
    $cartao         = Cartao::factory()->for($this->usuario)->for(Banco::factory())->fechaNoDia(28)->create();
    $this->parcelas = app(ParcelamentoService::class)->parcelar([
        'user_id'   => $this->usuario->id, 'banco_id' => $cartao->banco_id, 'cartao_id' => $cartao->id,
        'descricao' => 'Notebook', 'valor' => 300000, 'data' => '2026-12-10',
    ], 3);
    $this->uuid = $this->parcelas[0]->parcelamento;
});

it('bloqueia sem autenticação', function () {
    $this->deleteJson("/v1/parcelamentos/{$this->uuid}")->assertUnauthorized();
});

it('apaga todas as parcelas (soft delete) e responde 204', function () {
    $token = tokenDeUsuario($this->usuario);

    $this->withToken($token)->deleteJson("/v1/parcelamentos/{$this->uuid}")->assertNoContent();

    foreach ($this->parcelas as $parcela) {
        $this->assertSoftDeleted($parcela);
    }

    $this->withToken($token)->getJson("/v1/parcelamentos/{$this->uuid}")->assertNotFound();
    $this->withToken($token)->getJson('/v1/painel/quanto-devo')->assertNotFound();
    $this->withToken($token)->deleteJson("/v1/parcelamentos/{$this->uuid}")->assertNotFound();
});

it('responde 404 para compra de outro usuário e não apaga', function () {
    $this->withToken(tokenDeUsuario(User::factory()->create()))
        ->deleteJson("/v1/parcelamentos/{$this->uuid}")
        ->assertNotFound();

    expect(Lancamento::query()->where('parcelamento', $this->uuid)->count())->toBe(3);
});
