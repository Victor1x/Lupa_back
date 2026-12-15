<?php

use App\Actions\Painel\CalcularResumoAction;
use App\DTOs\Painel\{FiltroPainelData, ResumoData};
use App\Exceptions\Domain\LancamentosNaoEncontradosException;
use App\Models\{Banco, Cartao, Conta, Lancamento, User};

beforeEach(function () {
    $this->usuario = User::factory()->create();
    $this->banco   = Banco::factory()->create();
});

function calcularResumo(User $usuario, string $mes = '2026-12', ?Banco $banco = null): ResumoData
{
    return app(CalcularResumoAction::class)->execute(
        $usuario,
        new FiltroPainelData($mes, $banco?->id, $banco?->slug),
    );
}

function lancar(User $usuario, Banco $banco): \Database\Factories\LancamentoFactory
{
    return Lancamento::factory()->for($usuario)->for($banco);
}

it('soma gastos de todos os meios e separa os do cartão', function () {
    $cartao = Cartao::factory()->for($this->usuario)->for($this->banco)->fechaNoDia(28)->create();

    Lancamento::factory()->noCartao($cartao)->create(['valor' => 1000, 'data' => '2026-12-05']);
    lancar($this->usuario, $this->banco)->create(['meio' => 'debito', 'valor' => 2000]);
    lancar($this->usuario, $this->banco)->create(['meio' => 'pix', 'valor' => 3000]);

    $resumo = calcularResumo($this->usuario);

    expect($resumo->gastos)->toBe(6000)
        ->and($resumo->gastosCartao)->toBe(1000);
});

it('abate o estorno dos gastos e dos gastos no cartão', function () {
    $cartao = Cartao::factory()->for($this->usuario)->for($this->banco)->fechaNoDia(28)->create();

    Lancamento::factory()->noCartao($cartao)->create(['valor' => 10000, 'data' => '2026-12-05']);
    Lancamento::factory()->noCartao($cartao)->estorno(5000)->create(['data' => '2026-12-06']);

    $resumo = calcularResumo($this->usuario);

    expect($resumo->gastos)->toBe(5000)
        ->and($resumo->gastosCartao)->toBe(5000);
});

it('soma e conta as transferências para terceiros', function () {
    lancar($this->usuario, $this->banco)->transferencia()->create(['valor' => 180000]);
    lancar($this->usuario, $this->banco)->transferencia()->create(['valor' => 20000]);

    $resumo = calcularResumo($this->usuario);

    expect($resumo->transferencias)->toBe(200000)
        ->and($resumo->qtdTransferencias)->toBe(2)
        ->and($resumo->gastos)->toBe(0);
});

it('soma entre contas e aplicação em guardado', function () {
    lancar($this->usuario, $this->banco)->create(['natureza' => 'entre_contas', 'valor' => 50000]);
    lancar($this->usuario, $this->banco)->guardado()->create(['valor' => 100000]);

    $resumo = calcularResumo($this->usuario);

    expect($resumo->guardado)->toBe(150000)
        ->and($resumo->gastos)->toBe(0)
        ->and($resumo->transferencias)->toBe(0);
});

it('conta o pagamento de fatura só em faturas pagas', function () {
    lancar($this->usuario, $this->banco)->pagamentoFatura()->create(['valor' => 60000]);

    $resumo = calcularResumo($this->usuario);

    expect($resumo->faturasPagas)->toBe(60000)
        ->and($resumo->gastos)->toBe(0)
        ->and($resumo->guardado)->toBe(0);
});

it('não conta o resgate em nenhum KPI', function () {
    lancar($this->usuario, $this->banco)->resgate()->create(['valor' => 30000]);
    lancar($this->usuario, $this->banco)->receita()->create(['valor' => 905000]);

    $resumo = calcularResumo($this->usuario);

    expect($resumo->receitas)->toBe(905000)
        ->and($resumo->gastos + $resumo->transferencias + $resumo->guardado + $resumo->faturasPagas)->toBe(0);
});

it('ignora lançamentos de outra competência', function () {
    lancar($this->usuario, $this->banco)->create(['valor' => 1000, 'data' => '2026-12-10']);
    lancar($this->usuario, $this->banco)->create(['valor' => 9999, 'data' => '2027-01-10']);

    expect(calcularResumo($this->usuario)->gastos)->toBe(1000);
});

it('conta em dezembro a compra de novembro feita depois do fechamento', function () {
    $cartao = Cartao::factory()->for($this->usuario)->for($this->banco)->fechaNoDia(15)->create();

    Lancamento::factory()->noCartao($cartao)->create(['valor' => 12000, 'data' => '2026-11-20']);

    expect(calcularResumo($this->usuario)->gastosCartao)->toBe(12000);
});

it('usa o saldo atual das contas, qualquer que seja o mês', function () {
    Conta::factory()->for($this->usuario)->for($this->banco)->corrente()->create(['saldo' => 412390]);
    lancar($this->usuario, $this->banco)->create(['data' => '2025-03-10']);

    expect(calcularResumo($this->usuario, '2025-03')->saldoTotal)->toBe(412390);
});

it('lança exceção quando o mês não tem lançamentos', function () {
    calcularResumo($this->usuario);
})->throws(LancamentosNaoEncontradosException::class);
