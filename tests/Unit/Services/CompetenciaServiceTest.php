<?php

use App\Models\{Cartao, Lancamento};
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

describe('recálculo ao mudar o fechamento', function () {
    beforeEach(function () {
        Carbon::setTestNow(Carbon::parse('2026-12-20 12:00:00', 'America/Sao_Paulo'));
        $this->cartao = Cartao::factory()->fechaNoDia(28)->create();
    });

    it('move a compra para a fatura certa', function () {
        $compra = Lancamento::factory()->noCartao($this->cartao)->create(['data' => '2026-12-15']);
        expect($compra->competencia)->toBe('2026-12');

        $this->cartao->update(['dia_fechamento' => 10]);
        app(CompetenciaService::class)->recalcularDoCartao($this->cartao);

        expect($compra->fresh()?->competencia)->toBe('2027-01');
    });

    it('recalcula a partir do 1º dia do mês anterior', function () {
        $novembro = Lancamento::factory()->noCartao($this->cartao)->create(['data' => '2026-11-01']);

        $this->cartao->update(['dia_fechamento' => 1]);
        app(CompetenciaService::class)->recalcularDoCartao($this->cartao);

        expect($novembro->fresh()?->competencia)->toBe('2026-12');
    });

    it('não mexe nas compras antigas', function () {
        $outubro = Lancamento::factory()->noCartao($this->cartao)->create(['data' => '2026-10-31']);
        expect($outubro->competencia)->toBe('2026-11');

        $this->cartao->update(['dia_fechamento' => 1]);
        app(CompetenciaService::class)->recalcularDoCartao($this->cartao);

        expect($outubro->fresh()?->competencia)->toBe('2026-11');
    });

    it('não recalcula sozinho ao salvar o cartão (quem recalcula é a Action)', function () {
        $compra = Lancamento::factory()->noCartao($this->cartao)->create(['data' => '2026-12-15']);

        $this->cartao->update(['dia_fechamento' => 10]);

        expect($compra->fresh()?->competencia)->toBe('2026-12');
    });

    it('devolve quantos lançamentos mudaram de mês', function () {
        Lancamento::factory()->noCartao($this->cartao)->create(['data' => '2026-12-15']);
        Lancamento::factory()->noCartao($this->cartao)->create(['data' => '2026-12-05']);

        $this->cartao->update(['dia_fechamento' => 10]);

        expect(app(CompetenciaService::class)->recalcularDoCartao($this->cartao))->toBe(1);
    });

    it('não mexe nas compras de outro cartão', function () {
        $outro  = Cartao::factory()->fechaNoDia(28)->create();
        $compra = Lancamento::factory()->noCartao($outro)->create(['data' => '2026-12-15']);

        $this->cartao->update(['dia_fechamento' => 10]);
        app(CompetenciaService::class)->recalcularDoCartao($this->cartao);

        expect($compra->fresh()?->competencia)->toBe('2026-12');
    });
});
