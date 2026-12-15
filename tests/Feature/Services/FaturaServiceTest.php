<?php

use App\Enums\SituacaoFatura;
use App\Models\{Cartao, Lancamento, User};
use App\Services\FaturaService;
use Carbon\CarbonImmutable;

function servicoDeFaturas(): FaturaService
{
    return app(FaturaService::class);
}

function dia(string $data): CarbonImmutable
{
    return CarbonImmutable::parse($data, 'America/Sao_Paulo');
}

it('calcula o vencimento da fatura', function (int $fecha, int $vence, string $competencia, string $esperado) {
    $cartao = Cartao::factory()->make(['dia_fechamento' => $fecha, 'dia_vencimento' => $vence]);

    expect(servicoDeFaturas()->vencimento($cartao, $competencia)->toDateString())->toBe($esperado);
})->with([
    'vence depois do fechamento: mesmo mês'   => [15, 20, '2026-12', '2026-12-20'],
    'vence antes do fechamento: mês seguinte' => [28, 6, '2026-11', '2026-12-06'],
    'dia 31 em fevereiro: último dia'         => [20, 31, '2027-02', '2027-02-28'],
    'virada do ano'                           => [28, 6, '2026-12', '2027-01-06'],
]);

it('dá a situação da fatura nas datas de borda', function (string $hoje, SituacaoFatura $esperada) {
    $cartao = Cartao::factory()->make(['dia_fechamento' => 28, 'dia_vencimento' => 6]);

    expect(servicoDeFaturas()->situacao($cartao, '2026-12', 1000, dia($hoje)))->toBe($esperada);
})->with([
    'antes do fechamento'  => ['2026-12-27', SituacaoFatura::Aberta],
    'no dia do fechamento' => ['2026-12-28', SituacaoFatura::Fechada],
    'no dia do vencimento' => ['2027-01-06', SituacaoFatura::Fechada],
    'depois do vencimento' => ['2027-01-07', SituacaoFatura::Atrasada],
    'mês anterior'         => ['2026-11-20', SituacaoFatura::Futura],
]);

it('dá a fatura sem nada a pagar como paga', function () {
    $cartao = Cartao::factory()->make(['dia_fechamento' => 28, 'dia_vencimento' => 6]);

    expect(servicoDeFaturas()->situacao($cartao, '2026-11', 0, dia('2027-03-01')))->toBe(SituacaoFatura::Paga);
});

describe('pagamentos', function () {
    beforeEach(function () {
        $this->usuario = User::factory()->create();
        $this->cartao  = Cartao::factory()->for($this->usuario)->create(['dia_fechamento' => 28, 'dia_vencimento' => 6]);
        Lancamento::factory()->noCartao($this->cartao)->create(['valor' => 10000, 'data' => '2026-12-10']);
    });

    function faturasDe(Cartao $cartao, User $usuario, string $hoje = '2026-12-15'): array
    {
        return servicoDeFaturas()->emAberto($usuario, collect([$cartao]), dia($hoje))[$cartao->id] ?? [];
    }

    it('soma dois pagamentos parciais', function () {
        Lancamento::factory()->pagaFatura($this->cartao, '2026-12')->create(['valor' => 3000]);
        Lancamento::factory()->pagaFatura($this->cartao, '2026-12')->create(['valor' => 2000]);

        expect(faturasDe($this->cartao, $this->usuario)[0])
            ->toMatchArray(['pago' => 5000, 'restante' => 5000, 'situacao' => SituacaoFatura::Aberta]);
    });

    it('não transforma pagamento a mais em crédito', function () {
        Lancamento::factory()->noCartao($this->cartao)->create(['valor' => 4000, 'data' => '2027-01-10']);
        Lancamento::factory()->pagaFatura($this->cartao, '2026-12')->create(['valor' => 15000]);

        expect(faturasDe($this->cartao, $this->usuario))->toHaveCount(1)
            ->and(faturasDe($this->cartao, $this->usuario)[0])->toMatchArray(['competencia' => '2027-01', 'restante' => 4000]);
    });

    it('abate o pagamento antecipado da fatura aberta', function () {
        Lancamento::factory()->pagaFatura($this->cartao, '2026-12')->create(['valor' => 10000, 'data' => '2026-12-12']);

        expect(faturasDe($this->cartao, $this->usuario))->toBe([]);
    });

    it('não abate pagamento de outro cartão nem de outro mês', function () {
        $outro = Cartao::factory()->for($this->usuario)->create();
        Lancamento::factory()->pagaFatura($outro, '2026-12')->create(['valor' => 10000]);
        Lancamento::factory()->pagaFatura($this->cartao, '2026-11')->create(['valor' => 10000]);

        expect(faturasDe($this->cartao, $this->usuario)[0]['restante'])->toBe(10000);
    });

    it('não mostra fatura com valor negativo', function () {
        Lancamento::factory()->estorno(20000)->noCartao($this->cartao)->create(['data' => '2026-12-11']);

        expect(faturasDe($this->cartao, $this->usuario))->toBe([]);
    });
});
