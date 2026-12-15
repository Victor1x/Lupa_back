<?php

use App\Actions\Painel\CalcularQuantoDevoAction;
use App\DTOs\Painel\{FiltroBancoData, QuantoDevoData};
use App\Exceptions\Domain\NadaEmAbertoException;
use App\Models\{Banco, Cartao, Divida, Lancamento, User};
use App\Services\ParcelamentoService;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-15 12:00:00', 'America/Sao_Paulo'));
    $this->usuario = User::factory()->create();
    $this->banco   = Banco::factory()->create(['nome' => 'Nubank', 'slug' => 'nubank']);
    $this->cartao  = Cartao::factory()->for($this->usuario)->for($this->banco)
        ->create(['nome' => 'Nubank', 'dia_fechamento' => 28, 'dia_vencimento' => 6]);
});

function calcularQuantoDevo(User $usuario): QuantoDevoData
{
    return app(CalcularQuantoDevoAction::class)->execute($usuario, new FiltroBancoData());
}

it('abate o estorno da fatura', function () {
    Lancamento::factory()->noCartao($this->cartao)->create(['valor' => 10000, 'data' => '2026-12-05']);
    Lancamento::factory()->estorno(3000)->noCartao($this->cartao)->create(['data' => '2026-12-06']);

    expect(calcularQuantoDevo($this->usuario)->total)->toBe(7000);
});

it('não deixa a fatura negativa abater as outras', function () {
    Lancamento::factory()->estorno(30000)->noCartao($this->cartao)->create(['data' => '2026-12-06']);
    Lancamento::factory()->noCartao($this->cartao)->create(['valor' => 10000, 'data' => '2027-01-05']);

    $dados = calcularQuantoDevo($this->usuario);

    expect($dados->total)->toBe(10000)
        ->and(array_column($dados->cartoes[0]['faturas'], 'competencia'))->toBe(['2027-01']);
});

it('ignora o que não é compra no cartão', function () {
    Lancamento::factory()->noCartao($this->cartao)->create(['valor' => 1000, 'data' => '2026-12-05']);

    foreach (['receita', 'transferencia', 'guardado', 'resgate'] as $estado) {
        Lancamento::factory()->{$estado}()->noCartao($this->cartao)->create(['valor' => 9999, 'data' => '2026-12-05']);
    }

    Lancamento::factory()->for($this->usuario)->for($this->banco)->create(['valor' => 9999]);

    expect(calcularQuantoDevo($this->usuario)->total)->toBe(1000);
});

it('conta só as parcelas em fatura não paga', function () {
    app(ParcelamentoService::class)->parcelar([
        'user_id'   => $this->usuario->id, 'banco_id' => $this->banco->id, 'cartao_id' => $this->cartao->id,
        'descricao' => 'Notebook', 'valor' => 300000, 'data' => '2026-11-10',
    ], 3);
    Lancamento::factory()->pagaFatura($this->cartao, '2026-11')->create(['valor' => 100000]);

    expect(calcularQuantoDevo($this->usuario)->cartoes[0]['parcelamentos'])->toBe([
        ['descricao' => 'Notebook', 'valor_parcela' => 100000, 'parcelas' => 3, 'parcelas_restantes' => 2, 'restante' => 200000],
    ]);
});

it('ordena os cartões pelo vencimento mais próximo, com a atrasada primeiro', function () {
    $c6 = Cartao::factory()->for($this->usuario)->create(['nome' => 'C6', 'dia_fechamento' => 15, 'dia_vencimento' => 20]);
    $mp = Cartao::factory()->for($this->usuario)->create(['nome' => 'MP', 'dia_fechamento' => 3, 'dia_vencimento' => 10]);

    Lancamento::factory()->noCartao($this->cartao)->create(['valor' => 1000, 'data' => '2026-12-05']);
    Lancamento::factory()->noCartao($c6)->create(['valor' => 1000, 'data' => '2026-12-05']);
    Lancamento::factory()->noCartao($mp)->create(['valor' => 1000, 'data' => '2026-11-20']);

    expect(array_column(calcularQuantoDevo($this->usuario)->cartoes, 'nome'))->toBe(['MP', 'C6', 'Nubank'])
        ->and(calcularQuantoDevo($this->usuario)->cartoes[0]['faturas'][0]['situacao'])->toBe('atrasada');
});

it('lança exceção quando não há nada a pagar', function () {
    Lancamento::factory()->noCartao($this->cartao)->create(['valor' => 1000, 'data' => '2026-12-05']);
    Lancamento::factory()->pagaFatura($this->cartao, '2026-12')->create(['valor' => 1000]);

    calcularQuantoDevo($this->usuario);
})->throws(NadaEmAbertoException::class);

it('não mostra dívida quitada', function () {
    Lancamento::factory()->noCartao($this->cartao)->create(['valor' => 1000, 'data' => '2026-12-05']);
    Divida::factory()->for($this->usuario)->doBanco($this->banco)->quitada()->create();

    $dados = calcularQuantoDevo($this->usuario);

    expect($dados->dividas)->toBe([])->and($dados->totalDividas)->toBe(0)->and($dados->total)->toBe(1000);
});

it('ordena as dívidas pelo próximo vencimento e pela descrição', function () {
    foreach ([['C', 20], ['B', 5], ['A', 20]] as [$descricao, $dia]) {
        Divida::factory()->for($this->usuario)->doBanco($this->banco)->create(['descricao' => $descricao, 'dia_vencimento' => $dia]);
    }

    expect(array_column(calcularQuantoDevo($this->usuario)->dividas, 'descricao'))->toBe(['A', 'C', 'B']);
});

it('responde com a dívida mesmo sem fatura a pagar', function () {
    Divida::factory()->for($this->usuario)->doBanco($this->banco)->create(['restante' => 700000]);

    $dados = calcularQuantoDevo($this->usuario);

    expect($dados->cartoes)->toBe([])->and($dados->total)->toBe(700000)->and($dados->totalFaturas)->toBe(0);
});

it('lança exceção quando só há dívida quitada', function () {
    Divida::factory()->for($this->usuario)->doBanco($this->banco)->quitada()->create();

    calcularQuantoDevo($this->usuario);
})->throws(NadaEmAbertoException::class);
