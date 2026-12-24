<?php

use App\Models\{Cartao, Lancamento};

it('a migration apaga só o pagamento da fatura importado no cartão', function () {
    $cartao = Cartao::factory()->create();

    $pagamento = Lancamento::factory()->noCartao($cartao)->estorno(292544)->create(['descricao' => 'Inclusao de Pagamento Ciclo Corrente', 'pluggy_transaction_id' => 'p-1']);
    $estorno   = Lancamento::factory()->noCartao($cartao)->estorno(5000)->create(['descricao' => 'Estorno Tarifa Anuidade Diferenciada', 'pluggy_transaction_id' => 'p-2']);
    $compra    = Lancamento::factory()->noCartao($cartao)->create(['descricao' => 'Pagamento online loja X', 'pluggy_transaction_id' => 'p-3']);
    $manual    = Lancamento::factory()->noCartao($cartao)->estorno(1000)->create(['descricao' => 'Pagamento devolvido']);

    (require database_path('migrations/2026_12_24_000851_apagar_pagamentos_de_fatura_no_cartao.php'))->up();

    expect(Lancamento::query()->find($pagamento->id))->toBeNull()
        ->and(Lancamento::withTrashed()->find($pagamento->id)->trashed())->toBeTrue()
        ->and($estorno->fresh()->trashed())->toBeFalse()
        ->and($compra->fresh()->trashed())->toBeFalse()
        ->and($manual->fresh()->trashed())->toBeFalse();
});
