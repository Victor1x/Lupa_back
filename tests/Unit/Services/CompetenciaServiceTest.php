<?php

use App\Models\Cartao;
use App\Services\CompetenciaService;
use Illuminate\Support\Carbon;

function competencia(string $data, ?int $diaFechamento): string
{
    $cartao = $diaFechamento === null ? null : new Cartao(['dia_fechamento' => $diaFechamento]);

    return app(CompetenciaService::class)->calcular(Carbon::parse($data), $cartao);
}

it('usa o mês da data quando não é cartão', function () {
    expect(competencia('2026-12-30', null))->toBe('2026-12');
});

it('calcula o mês da fatura pelo dia de fechamento', function (string $data, int $fechamento, string $esperado) {
    expect(competencia($data, $fechamento))->toBe($esperado);
})->with([
    'antes do fechamento fica no mês'            => ['2026-12-27', 28, '2026-12'],
    'no dia do fechamento vai para o seguinte'   => ['2026-12-28', 28, '2027-01'],
    'depois do fechamento vai para o seguinte'   => ['2026-11-20', 15, '2026-12'],
    'fechamento 31 em fevereiro fecha no dia 28' => ['2027-02-28', 31, '2027-03'],
    'fevereiro antes do último dia fica no mês'  => ['2027-02-27', 31, '2027-02'],
    'fechamento no dia 1'                        => ['2026-12-01', 1, '2027-01'],
    'janeiro 31 não pula fevereiro'              => ['2027-01-31', 30, '2027-02'],
]);
