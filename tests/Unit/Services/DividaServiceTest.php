<?php

use App\Models\Divida;
use App\Services\DividaService;
use Carbon\CarbonImmutable;

function servicoDeDividas(): DividaService
{
    return app(DividaService::class);
}

it('dá o próximo vencimento a partir de hoje', function (string $hoje, int $dia, string $esperado) {
    $divida = Divida::factory()->make(['dia_vencimento' => $dia]);

    expect(servicoDeDividas()->proximoVencimento($divida, CarbonImmutable::parse($hoje, 'America/Sao_Paulo'))->toDateString())
        ->toBe($esperado);
})->with([
    'já passou no mês'       => ['2026-12-15', 10, '2027-01-10'],
    'vence hoje'             => ['2027-01-10', 10, '2027-01-10'],
    'dia 31 em janeiro'      => ['2027-01-15', 31, '2027-01-31'],
    'dia 31 em fevereiro'    => ['2027-02-01', 31, '2027-02-28'],
    'passou o 31 de janeiro' => ['2027-01-31', 30, '2027-02-28'],
]);

it('calcula o percentual pago com uma casa', function (int $total, int $restante, float $esperado) {
    $divida = Divida::factory()->make(['total' => $total, 'restante' => $restante]);

    expect(servicoDeDividas()->percentualPago($divida))->toBe($esperado);
})->with([
    'parte paga' => [1200000, 700000, 41.7],
    'nada pago'  => [1200000, 1200000, 0.0],
    'tudo pago'  => [1200000, 0, 100.0],
]);
