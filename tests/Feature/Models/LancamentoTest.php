<?php

use App\Models\{Cartao, Lancamento};

it('grava a competência ao criar', function () {
    $cartao = Cartao::factory()->fechaNoDia(28)->create();

    $lancamento = Lancamento::factory()->noCartao($cartao)->create(['data' => '2026-12-28']);

    expect($lancamento->fresh()?->competencia)->toBe('2027-01');
});

it('recalcula a competência ao mudar a data', function () {
    $lancamento = Lancamento::factory()->create(['data' => '2026-12-10']);

    $lancamento->update(['data' => '2027-01-02']);

    expect($lancamento->fresh()?->competencia)->toBe('2027-01');
});

it('recalcula a competência ao mudar o cartão', function () {
    $cartao     = Cartao::factory()->fechaNoDia(5)->create();
    $lancamento = Lancamento::factory()->create(['data' => '2026-12-10', 'user_id' => $cartao->user_id]);

    expect($lancamento->competencia)->toBe('2026-12');

    $lancamento->update(['cartao_id' => $cartao->id]);

    expect($lancamento->fresh()?->competencia)->toBe('2027-01');
});

it('ignora a competência enviada por quem cria', function () {
    $lancamento              = Lancamento::factory()->create(['data' => '2026-12-10']);
    $lancamento->competencia = '1999-01';
    $lancamento->save();

    expect($lancamento->fresh()?->competencia)->toBe('2026-12');
});
