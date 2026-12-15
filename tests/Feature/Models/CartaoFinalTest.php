<?php

use App\Exceptions\Domain\FinalDeOutroCartaoException;
use App\Models\{Cartao, CartaoFinal, Lancamento};
use Illuminate\Database\QueryException;

it('não aceita o mesmo número duas vezes no mesmo cartão', function () {
    $cartao = Cartao::factory()->create();
    CartaoFinal::factory()->for($cartao)->create(['final' => '1234']);
    CartaoFinal::factory()->for($cartao)->create(['final' => '1234']);
})->throws(QueryException::class);

it('aceita o mesmo número em cartões diferentes', function () {
    CartaoFinal::factory()->create(['final' => '1234']);
    CartaoFinal::factory()->create(['final' => '1234']);

    expect(CartaoFinal::query()->where('final', '1234')->count())->toBe(2);
});

it('apaga os números junto com o cartão', function () {
    $cartao = Cartao::factory()->create();
    CartaoFinal::factory()->count(2)->for($cartao)->create();

    $cartao->delete();

    expect(CartaoFinal::query()->count())->toBe(0);
});

it('deixa a compra sem número quando o número é apagado', function () {
    $final      = CartaoFinal::factory()->create();
    $lancamento = Lancamento::factory()->comFinal($final)->create();

    $final->delete();

    expect($lancamento->fresh()?->cartao_final_id)->toBeNull()
        ->and($lancamento->fresh()?->cartao_id)->toBe($final->cartao_id);
});

it('preenche o cartão pelo número', function () {
    $final = CartaoFinal::factory()->create();

    $lancamento = Lancamento::factory()->create([
        'user_id'         => $final->cartao->user_id,
        'banco_id'        => $final->cartao->banco_id,
        'cartao_final_id' => $final->id,
    ]);

    expect($lancamento->fresh()?->cartao_id)->toBe($final->cartao_id);
});

it('calcula a competência pelo cartão do número', function () {
    $cartao = Cartao::factory()->fechaNoDia(10)->create();
    $final  = CartaoFinal::factory()->for($cartao)->create();

    $lancamento = Lancamento::factory()->create([
        'user_id'         => $cartao->user_id,
        'banco_id'        => $cartao->banco_id,
        'cartao_final_id' => $final->id,
        'data'            => '2026-12-15',
    ]);

    expect($lancamento->fresh()?->competencia)->toBe('2027-01');
});

it('recusa número de outro cartão', function () {
    $cartao = Cartao::factory()->create();
    $final  = CartaoFinal::factory()->create();

    Lancamento::factory()->noCartao($cartao)->create(['cartao_final_id' => $final->id]);
})->throws(FinalDeOutroCartaoException::class);

it('responde 422 com o código do erro', function () {
    $resposta = (new FinalDeOutroCartaoException())->render();

    expect($resposta->getStatusCode())->toBe(422)
        ->and($resposta->getData(true))->toBe(['message' => 'Este número não é deste cartão.', 'code' => 'FINAL_DE_OUTRO_CARTAO']);
});
