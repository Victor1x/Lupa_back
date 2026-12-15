<?php

use App\Actions\Painel\CalcularGastosMensaisAction;
use App\DTOs\Painel\{FiltroPainelData, GastosMensaisData};
use App\Enums\FiltroGrafico;
use App\Exceptions\Domain\LancamentosNaoEncontradosException;
use App\Models\{Banco, Cartao, Lancamento, User};
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->usuario = User::factory()->create();
    $this->banco   = Banco::factory()->create(['slug' => 'nubank', 'nome' => 'Nubank']);
});

function calcularGastosMensais(User $usuario, string $ate = '2026-12', FiltroGrafico $filtro = FiltroGrafico::Gastos): GastosMensaisData
{
    return app(CalcularGastosMensaisAction::class)->execute($usuario, new FiltroPainelData($ate), $filtro);
}

/** @return array<string, int> mês => total */
function totaisPorMes(GastosMensaisData $dados): array
{
    return array_column($dados->meses, 'total', 'mes');
}

it('considera só os 12 meses que terminam no mês pedido', function () {
    Lancamento::factory()->for($this->usuario)->for($this->banco)->create(['valor' => 1000, 'data' => '2026-01-15']);
    Lancamento::factory()->for($this->usuario)->for($this->banco)->create(['valor' => 9999, 'data' => '2025-12-31']);

    $dados = calcularGastosMensais($this->usuario);

    expect(array_keys(totaisPorMes($dados)))->toHaveCount(12)
        ->and($dados->meses[0]['mes'])->toBe('2026-01')
        ->and($dados->meses[11]['mes'])->toBe('2026-12')
        ->and(totaisPorMes($dados)['2026-01'])->toBe(1000)
        ->and(array_sum(totaisPorMes($dados)))->toBe(1000);
});

it('não pula fevereiro quando hoje é dia 31', function () {
    Carbon::setTestNow('2027-03-31 12:00:00');
    Lancamento::factory()->for($this->usuario)->for($this->banco)->create(['data' => '2027-02-10']);

    $meses = array_column(calcularGastosMensais($this->usuario, '2027-02')->meses, 'mes');

    expect($meses)->toBe([
        '2026-03', '2026-04', '2026-05', '2026-06', '2026-07', '2026-08',
        '2026-09', '2026-10', '2026-11', '2026-12', '2027-01', '2027-02',
    ]);

    Carbon::setTestNow();
});

it('coloca a compra do dia do fechamento no mês seguinte', function () {
    $cartao = Cartao::factory()->for($this->usuario)->for($this->banco)->fechaNoDia(28)->create();
    Lancamento::factory()->noCartao($cartao)->create(['valor' => 15000, 'data' => '2026-11-28']);

    $totais = totaisPorMes(calcularGastosMensais($this->usuario, '2026-12', FiltroGrafico::Cartao));

    expect($totais['2026-11'])->toBe(0)->and($totais['2026-12'])->toBe(15000);
});

it('abate o estorno no mês', function () {
    Lancamento::factory()->for($this->usuario)->for($this->banco)->create(['valor' => 10000]);
    Lancamento::factory()->for($this->usuario)->for($this->banco)->estorno(5000)->create();

    expect(totaisPorMes(calcularGastosMensais($this->usuario))['2026-12'])->toBe(5000);
});

it('não mostra resgate em nenhum filtro', function () {
    Lancamento::factory()->for($this->usuario)->for($this->banco)->resgate()->create();

    foreach (FiltroGrafico::cases() as $filtro) {
        expect(fn () => calcularGastosMensais($this->usuario, '2026-12', $filtro))
            ->toThrow(LancamentosNaoEncontradosException::class);
    }
});

it('conta o pagamento de fatura só em faturas pagas', function () {
    Lancamento::factory()->for($this->usuario)->for($this->banco)->pagamentoFatura()->create(['valor' => 60000]);

    expect(totaisPorMes(calcularGastosMensais($this->usuario, '2026-12', FiltroGrafico::FaturasPagas))['2026-12'])->toBe(60000)
        ->and(fn () => calcularGastosMensais($this->usuario, '2026-12', FiltroGrafico::Guardado))->toThrow(LancamentosNaoEncontradosException::class)
        ->and(fn () => calcularGastosMensais($this->usuario, '2026-12', FiltroGrafico::Gastos))->toThrow(LancamentosNaoEncontradosException::class);
});

it('mostra zero nos meses em que o banco não teve lançamento', function () {
    Lancamento::factory()->for($this->usuario)->for($this->banco)->create(['valor' => 1000, 'data' => '2026-06-10']);

    $dados = calcularGastosMensais($this->usuario);

    expect($dados->bancos)->toBe(['nubank'])
        ->and(array_column($dados->meses, 'por_banco'))->each->toHaveKey('nubank')
        ->and($dados->meses[0]['por_banco'])->toBe(['nubank' => 0])
        ->and($dados->meses[5]['por_banco'])->toBe(['nubank' => 1000]);
});

it('não mostra banco sem lançamento do filtro na janela', function () {
    $c6 = Banco::factory()->create(['slug' => 'c6', 'nome' => 'C6 Bank']);
    Lancamento::factory()->for($this->usuario)->for($this->banco)->create(['valor' => 1000]);
    Lancamento::factory()->for($this->usuario)->for($c6)->receita()->create(['valor' => 5000]);

    $dados = calcularGastosMensais($this->usuario);

    expect($dados->bancos)->toBe(['nubank'])
        ->and($dados->meses[11]['por_banco'])->toBe(['nubank' => 1000]);
});

it('ordena os bancos pelo nome', function () {
    $c6 = Banco::factory()->create(['slug' => 'c6', 'nome' => 'C6 Bank']);
    Lancamento::factory()->for($this->usuario)->for($this->banco)->create();
    Lancamento::factory()->for($this->usuario)->for($c6)->create();

    expect(calcularGastosMensais($this->usuario)->bancos)->toBe(['c6', 'nubank']);
});

it('lança exceção quando o filtro não tem nada na janela', function () {
    calcularGastosMensais($this->usuario);
})->throws(LancamentosNaoEncontradosException::class);
