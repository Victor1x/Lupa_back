<?php

use App\Models\{Banco, Cartao, CartaoFinal, Lancamento, User};
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-15 12:00:00', 'America/Sao_Paulo'));
    $this->usuario = User::factory()->create();
    $this->cartao  = Cartao::factory()->for($this->usuario)->for(Banco::factory()->create())->fechaNoDia(28)->create();
    $this->final   = CartaoFinal::factory()->for($this->cartao)->create(['final' => '4821']);
});

it('bloqueia sem autenticação', function () {
    $this->deleteJson("/v1/cartoes/{$this->cartao->id}")->assertUnauthorized();
});

it('apaga de vez o cartão sem lançamentos, com os números', function () {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->deleteJson("/v1/cartoes/{$this->cartao->id}")
        ->assertNoContent();

    $this->assertModelMissing($this->cartao);
    $this->assertModelMissing($this->final);

    $this->withToken(tokenDeUsuario($this->usuario))->getJson('/v1/cartoes')->assertJsonPath('data', []);
});

it('recusa com 409 o cartão com compras, sem apagar nada', function () {
    Lancamento::factory()->count(2)->noCartao($this->cartao)->create(['data' => '2026-12-10']);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->deleteJson("/v1/cartoes/{$this->cartao->id}")
        ->assertStatus(409)
        ->assertExactJson([
            'message'     => 'Este cartão tem 2 lançamentos. Apague-os ou mude-os de cartão antes.',
            'code'        => 'CARTAO_COM_LANCAMENTOS',
            'lancamentos' => 2,
        ]);

    $this->assertModelExists($this->cartao);
    $this->assertModelExists($this->final);
});

it('recusa com 409 o cartão com pagamento da fatura dele', function () {
    Lancamento::factory()->pagaFatura($this->cartao, '2026-11')->create(['data' => '2026-12-06']);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->deleteJson("/v1/cartoes/{$this->cartao->id}")
        ->assertStatus(409)
        ->assertJsonPath('lancamentos', 1)
        ->assertJsonPath('message', 'Este cartão tem 1 lançamento. Apague-o ou mude-o de cartão antes.');
});

it('com só lançamentos apagados, apaga o cartão e eles de vez', function () {
    $apagado = Lancamento::factory()->noCartao($this->cartao)->comFinal($this->final)->create(['data' => '2026-12-10']);
    $apagado->delete();

    $this->withToken(tokenDeUsuario($this->usuario))
        ->deleteJson("/v1/cartoes/{$this->cartao->id}")
        ->assertNoContent();

    $this->assertModelMissing($this->cartao);
    expect(Lancamento::withTrashed()->find($apagado->id))->toBeNull();
});

it('não mexe nos lançamentos apagados de outro cartão', function () {
    $outro   = Cartao::factory()->for($this->usuario)->create();
    $apagado = Lancamento::factory()->noCartao($outro)->create(['data' => '2026-12-10']);
    $apagado->delete();

    $this->withToken(tokenDeUsuario($this->usuario))
        ->deleteJson("/v1/cartoes/{$this->cartao->id}")
        ->assertNoContent();

    expect(Lancamento::withTrashed()->find($apagado->id))->not->toBeNull();
});

it('responde 404 para cartão de outro usuário, sem apagar', function () {
    $deOutro = Cartao::factory()->create();

    $this->withToken(tokenDeUsuario($this->usuario))
        ->deleteJson("/v1/cartoes/{$deOutro->id}")
        ->assertNotFound()
        ->assertJsonPath('code', 'CARTAO_NAO_ENCONTRADO');

    $this->assertModelExists($deOutro);
});
