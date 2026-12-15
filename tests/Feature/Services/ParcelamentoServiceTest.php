<?php

use App\Enums\{Meio, Natureza};
use App\Models\{Cartao, User};
use App\Services\ParcelamentoService;
use Carbon\CarbonImmutable;

function parcelamentos(): ParcelamentoService
{
    return app(ParcelamentoService::class);
}

it('cria uma linha por parcela com o mesmo parcelamento', function () {
    $cartao = Cartao::factory()->for(User::factory())->create(['dia_fechamento' => 28]);

    $parcelas = parcelamentos()->parcelar([
        'user_id'   => $cartao->user_id, 'banco_id' => $cartao->banco_id, 'cartao_id' => $cartao->id,
        'descricao' => 'Notebook', 'valor' => 300000, 'data' => '2027-01-10',
    ], 3);

    expect($parcelas)->toHaveCount(3)
        ->and(collect($parcelas)->pluck('parcelamento')->unique())->toHaveCount(1)
        ->and(collect($parcelas)->pluck('parcela')->all())->toBe([1, 2, 3])
        ->and(collect($parcelas)->pluck('valor')->all())->toBe([100000, 100000, 100000])
        ->and(collect($parcelas)->pluck('competencia')->all())->toBe(['2027-01', '2027-02', '2027-03'])
        ->and($parcelas[0]->parcelas)->toBe(3)
        ->and($parcelas[0]->natureza)->toBe(Natureza::Gasto)
        ->and($parcelas[0]->meio)->toBe(Meio::Cartao);
});

it('põe o resto da divisão na primeira parcela', function () {
    expect(array_column(parcelamentos()->planejar(1000, 3, CarbonImmutable::parse('2027-01-10')), 'valor'))
        ->toBe([334, 333, 333]);
});

it('não pula fevereiro', function () {
    expect(array_column(parcelamentos()->planejar(3000, 3, CarbonImmutable::parse('2027-01-31')), 'data'))
        ->toBe(['2027-01-31', '2027-02-28', '2027-03-31']);
});

it('calcula a competência de cada parcela pelo fechamento do cartão', function () {
    $cartao = Cartao::factory()->for(User::factory())->create(['dia_fechamento' => 10]);

    $parcelas = parcelamentos()->parcelar([
        'user_id'   => $cartao->user_id, 'banco_id' => $cartao->banco_id, 'cartao_id' => $cartao->id,
        'descricao' => 'TV', 'valor' => 2000, 'data' => '2026-12-10',
    ], 2);

    expect(collect($parcelas)->pluck('competencia')->all())->toBe(['2027-01', '2027-02']);
});

it('recusa número de parcelas fora de 2 a 48', function (int $parcelas) {
    parcelamentos()->planejar(1000, $parcelas, CarbonImmutable::parse('2027-01-10'));
})->with([1, 49])->throws(InvalidArgumentException::class);

it('recusa compra parcelada sem cartão', function () {
    $usuario = User::factory()->create();

    parcelamentos()->parcelar([
        'user_id'   => $usuario->id, 'banco_id' => Cartao::factory()->for($usuario)->create()->banco_id,
        'descricao' => 'TV', 'valor' => 2000, 'data' => '2026-12-10',
    ], 2);
})->throws(InvalidArgumentException::class);
