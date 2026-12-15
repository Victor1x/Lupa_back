<?php

use App\Models\{Cartao, CartaoFinal, Lancamento, User};
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-15 12:00:00', 'America/Sao_Paulo'));
    $this->usuario = User::factory()->create();
    $this->cartao  = Cartao::factory()->for($this->usuario)->fechaNoDia(28)->create();
    $this->final   = CartaoFinal::factory()->for($this->cartao)->create(['final' => '5678']);
    $this->url     = "/v1/cartoes/{$this->cartao->id}/finais/{$this->final->id}";
});

it('bloqueia sem autenticação', function () {
    $this->deleteJson($this->url)->assertUnauthorized();
});

it('apaga de vez o número sem compras', function () {
    $this->withToken(tokenDeUsuario($this->usuario))->deleteJson($this->url)->assertNoContent();

    $this->assertModelMissing($this->final);
    $this->assertModelExists($this->cartao);
});

it('recusa com 409 o número com compras, sem apagar', function () {
    Lancamento::factory()->count(3)->noCartao($this->cartao)->comFinal($this->final)->create(['data' => '2026-12-10']);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->deleteJson($this->url)
        ->assertStatus(409)
        ->assertExactJson([
            'message'     => 'Este número tem 3 compras. Apague-as ou troque o número delas antes.',
            'code'        => 'CARTAO_FINAL_COM_LANCAMENTOS',
            'lancamentos' => 3,
        ]);

    $this->assertModelExists($this->final);
});

it('com uma compra, a mensagem fica no singular', function () {
    Lancamento::factory()->noCartao($this->cartao)->comFinal($this->final)->create(['data' => '2026-12-10']);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->deleteJson($this->url)
        ->assertStatus(409)
        ->assertJsonPath('message', 'Este número tem 1 compra. Apague-a ou troque o número dela antes.');
});

it('com só compras apagadas, apaga o número e elas perdem o número', function () {
    $apagada = Lancamento::factory()->noCartao($this->cartao)->comFinal($this->final)->create(['data' => '2026-12-10']);
    $apagada->delete();

    $this->withToken(tokenDeUsuario($this->usuario))->deleteJson($this->url)->assertNoContent();

    $this->assertModelMissing($this->final);
    expect(Lancamento::withTrashed()->find($apagada->id)?->cartao_final_id)->toBeNull();
});

it('responde 404 para número de outro cartão', function () {
    $outro = Cartao::factory()->for($this->usuario)->create();

    $this->withToken(tokenDeUsuario($this->usuario))
        ->deleteJson("/v1/cartoes/{$outro->id}/finais/{$this->final->id}")
        ->assertNotFound()
        ->assertJsonPath('code', 'CARTAO_FINAL_NAO_ENCONTRADO');

    $this->assertModelExists($this->final);
});

it('responde 404 para cartão de outro usuário', function () {
    $deOutro = Cartao::factory()->create();
    $final   = CartaoFinal::factory()->for($deOutro)->create();

    $this->withToken(tokenDeUsuario($this->usuario))
        ->deleteJson("/v1/cartoes/{$deOutro->id}/finais/{$final->id}")
        ->assertNotFound()
        ->assertJsonPath('code', 'CARTAO_NAO_ENCONTRADO');

    $this->assertModelExists($final);
});
