<?php

use App\Actions\Painel\CalcularSaldosAction;
use App\DTOs\Painel\{FiltroBancoData, SaldosData};
use App\Enums\TipoConta;
use App\Exceptions\Domain\ContasNaoEncontradasException;
use App\Models\{Banco, Conta, User};
use Illuminate\Database\UniqueConstraintViolationException;

beforeEach(function () {
    $this->usuario = User::factory()->create();
});

function calcularSaldos(User $usuario, ?Banco $banco = null): SaldosData
{
    return app(CalcularSaldosAction::class)->execute(
        $usuario,
        new FiltroBancoData($banco?->id, $banco?->slug),
    );
}

function criarConta(User $usuario, Banco $banco, TipoConta $tipo, int $saldo): Conta
{
    return Conta::factory()->for($usuario)->for($banco)->create(['tipo' => $tipo, 'saldo' => $saldo]);
}

it('soma os dados do mock do front', function () {
    $nubank      = Banco::factory()->create(['slug' => 'nubank', 'nome' => 'Nubank']);
    $c6          = Banco::factory()->create(['slug' => 'c6', 'nome' => 'C6 Bank']);
    $mercadopago = Banco::factory()->create(['slug' => 'mercadopago', 'nome' => 'Mercado Pago']);

    criarConta($this->usuario, $nubank, TipoConta::Corrente, 412390);
    criarConta($this->usuario, $nubank, TipoConta::Poupanca, 1250000);
    criarConta($this->usuario, $c6, TipoConta::Corrente, 98712);
    criarConta($this->usuario, $mercadopago, TipoConta::Corrente, 23455);
    criarConta($this->usuario, $mercadopago, TipoConta::Poupanca, 310000);

    $saldos = calcularSaldos($this->usuario);

    expect($saldos->total)->toBe(2094557)
        ->and($saldos->porTipo)->toBe([
            ['tipo' => TipoConta::Corrente, 'valor' => 534557, 'percentual' => 25.5],
            ['tipo' => TipoConta::Poupanca, 'valor' => 1560000, 'percentual' => 74.5],
        ])
        ->and($saldos->porBanco)->toBe([
            ['banco' => 'nubank', 'saldo' => 1662390],
            ['banco' => 'mercadopago', 'saldo' => 333455],
            ['banco' => 'c6', 'saldo' => 98712],
        ]);
});

it('mostra o tipo sem conta com valor e percentual zero', function () {
    criarConta($this->usuario, Banco::factory()->create(), TipoConta::Corrente, 5000);

    $saldos = calcularSaldos($this->usuario);

    expect($saldos->porTipo)->toBe([
        ['tipo' => TipoConta::Corrente, 'valor' => 5000, 'percentual' => 100.0],
        ['tipo' => TipoConta::Poupanca, 'valor' => 0, 'percentual' => 0.0],
    ]);
});

it('faz os percentuais somarem exatamente 100', function () {
    $banco = Banco::factory()->create();
    criarConta($this->usuario, $banco, TipoConta::Corrente, 1225);
    criarConta($this->usuario, $banco, TipoConta::Poupanca, 8775);

    $saldos = calcularSaldos($this->usuario);

    $soma = array_sum(array_column($saldos->porTipo, 'percentual'));

    expect(round($soma, 1))->toBe(100.0)
        ->and($saldos->porTipo[0]['percentual'])->toBe(12.3)
        ->and($saldos->porTipo[1]['percentual'])->toBe(87.7);
});

it('mantém o sinal do saldo quando o total é negativo', function () {
    $banco = Banco::factory()->create();
    criarConta($this->usuario, $banco, TipoConta::Corrente, -50000);
    criarConta($this->usuario, $banco, TipoConta::Poupanca, 20000);

    $saldos = calcularSaldos($this->usuario);

    expect($saldos->total)->toBe(-30000)
        ->and(array_column($saldos->porTipo, 'percentual'))->toBe([-166.7, 66.7]);
});

it('dá percentuais negativos quando todos os saldos são negativos', function () {
    $banco = Banco::factory()->create();
    criarConta($this->usuario, $banco, TipoConta::Corrente, -30000);
    criarConta($this->usuario, $banco, TipoConta::Poupanca, -10000);

    expect(array_column(calcularSaldos($this->usuario)->porTipo, 'percentual'))->toBe([-75.0, -25.0]);
});

it('faz os percentuais somarem exatamente -100 quando o total é negativo', function () {
    $banco = Banco::factory()->create();
    criarConta($this->usuario, $banco, TipoConta::Corrente, -1225);
    criarConta($this->usuario, $banco, TipoConta::Poupanca, -8775);

    $percentuais = array_column(calcularSaldos($this->usuario)->porTipo, 'percentual');

    expect(round(array_sum($percentuais), 1))->toBe(-100.0)
        ->and($percentuais)->toBe([-12.3, -87.7]);
});

it('zera os percentuais quando o total é zero', function () {
    $banco = Banco::factory()->create();
    criarConta($this->usuario, $banco, TipoConta::Corrente, -20000);
    criarConta($this->usuario, $banco, TipoConta::Poupanca, 20000);

    expect(array_column(calcularSaldos($this->usuario)->porTipo, 'percentual'))->toBe([0.0, 0.0]);
});

it('ordena os bancos do maior saldo para o menor', function () {
    criarConta($this->usuario, Banco::factory()->create(['slug' => 'pequeno']), TipoConta::Corrente, 100);
    criarConta($this->usuario, Banco::factory()->create(['slug' => 'grande']), TipoConta::Corrente, 900);
    criarConta($this->usuario, Banco::factory()->create(['slug' => 'medio']), TipoConta::Corrente, 500);

    expect(array_column(calcularSaldos($this->usuario)->porBanco, 'banco'))
        ->toBe(['grande', 'medio', 'pequeno']);
});

it('desempata bancos com o mesmo saldo pelo nome', function () {
    criarConta($this->usuario, Banco::factory()->create(['slug' => 'zeta', 'nome' => 'Zeta']), TipoConta::Corrente, 300);
    criarConta($this->usuario, Banco::factory()->create(['slug' => 'alfa', 'nome' => 'Alfa']), TipoConta::Corrente, 300);

    expect(array_column(calcularSaldos($this->usuario)->porBanco, 'banco'))
        ->toBe(['alfa', 'zeta']);
});

it('considera só o banco filtrado em todos os blocos', function () {
    $nubank = Banco::factory()->create(['slug' => 'nubank']);
    $c6     = Banco::factory()->create(['slug' => 'c6']);
    criarConta($this->usuario, $nubank, TipoConta::Corrente, 1000);
    criarConta($this->usuario, $c6, TipoConta::Poupanca, 9000);

    $saldos = calcularSaldos($this->usuario, $nubank);

    expect($saldos->banco)->toBe('nubank')
        ->and($saldos->total)->toBe(1000)
        ->and(array_column($saldos->porTipo, 'valor'))->toBe([1000, 0])
        ->and($saldos->porBanco)->toBe([['banco' => 'nubank', 'saldo' => 1000]]);
});

it('ignora contas de outro usuário', function () {
    $banco = Banco::factory()->create();
    criarConta($this->usuario, $banco, TipoConta::Corrente, 1000);
    criarConta(User::factory()->create(), $banco, TipoConta::Corrente, 50000);

    expect(calcularSaldos($this->usuario)->total)->toBe(1000);
});

it('lança exceção quando não há contas', function () {
    calcularSaldos($this->usuario);
})->throws(ContasNaoEncontradasException::class);

it('não permite duas contas do mesmo tipo no mesmo banco para o mesmo usuário', function () {
    $banco = Banco::factory()->create();
    criarConta($this->usuario, $banco, TipoConta::Corrente, 1000);
    criarConta($this->usuario, $banco, TipoConta::Corrente, 2000);
})->throws(UniqueConstraintViolationException::class);
