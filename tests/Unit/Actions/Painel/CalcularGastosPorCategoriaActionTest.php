<?php

use App\Actions\Painel\CalcularGastosPorCategoriaAction;
use App\DTOs\Painel\{CategoriasData, FiltroPainelData};
use App\Enums\Meio;
use App\Exceptions\Domain\LancamentosNaoEncontradosException;
use App\Models\{Banco, Cartao, Categoria, Lancamento, User};

beforeEach(function () {
    $this->usuario = User::factory()->create();
    $this->banco   = Banco::factory()->create();
    $this->mercado = Categoria::factory()->create(['slug' => 'mercado', 'nome' => 'Mercado']);
    $this->lazer   = Categoria::factory()->create(['slug' => 'lazer', 'nome' => 'Lazer']);
});

function calcularCategorias(User $usuario, string $mes = '2026-12'): CategoriasData
{
    return app(CalcularGastosPorCategoriaAction::class)->execute($usuario, new FiltroPainelData($mes));
}

/** @return array<string, int> nome => valor */
function valoresPorNome(CategoriasData $dados): array
{
    return array_column($dados->categorias, 'valor', 'nome');
}

it('soma os gastos da mesma categoria e conta os lançamentos', function () {
    Lancamento::factory()->count(2)->for($this->usuario)->for($this->banco)->daCategoria($this->mercado)->create(['valor' => 1000]);

    $dados = calcularCategorias($this->usuario);

    expect($dados->categorias)->toHaveCount(1)
        ->and($dados->categorias[0])->toMatchArray(['slug' => 'mercado', 'nome' => 'Mercado', 'valor' => 2000, 'quantidade' => 2])
        ->and($dados->total)->toBe(2000);
});

it('considera os gastos de todos os meios', function () {
    $cartao = Cartao::factory()->for($this->usuario)->for($this->banco)->create(['dia_fechamento' => 28]);

    Lancamento::factory()->noCartao($cartao)->daCategoria($this->mercado)->create(['valor' => 100, 'data' => '2026-12-05']);
    Lancamento::factory()->for($this->usuario)->for($this->banco)->daCategoria($this->mercado)->create(['valor' => 200, 'meio' => Meio::Debito]);
    Lancamento::factory()->for($this->usuario)->for($this->banco)->daCategoria($this->mercado)->create(['valor' => 300, 'meio' => Meio::Pix]);

    expect(calcularCategorias($this->usuario)->total)->toBe(600);
});

it('ignora o que não é gasto, mesmo com categoria', function () {
    Lancamento::factory()->for($this->usuario)->for($this->banco)->daCategoria($this->mercado)->create(['valor' => 100]);

    foreach (['receita', 'transferencia', 'guardado', 'pagamentoFatura', 'resgate'] as $estado) {
        Lancamento::factory()->{$estado}()->for($this->usuario)->for($this->banco)->daCategoria($this->lazer)->create(['valor' => 9999]);
    }

    expect(valoresPorNome(calcularCategorias($this->usuario)))->toBe(['Mercado' => 100]);
});

it('abate o estorno na categoria', function () {
    Lancamento::factory()->for($this->usuario)->for($this->banco)->daCategoria($this->mercado)->create(['valor' => 5000]);
    Lancamento::factory()->estorno(1500)->for($this->usuario)->for($this->banco)->daCategoria($this->mercado)->create();

    expect(valoresPorNome(calcularCategorias($this->usuario)))->toBe(['Mercado' => 3500]);
});

it('mostra a categoria negativa quando só há estorno', function () {
    Lancamento::factory()->for($this->usuario)->for($this->banco)->daCategoria($this->mercado)->create(['valor' => 1000]);
    Lancamento::factory()->estorno(2000)->for($this->usuario)->for($this->banco)->daCategoria($this->lazer)->create();

    $dados = calcularCategorias($this->usuario);

    expect(valoresPorNome($dados))->toBe(['Mercado' => 1000, 'Lazer' => -2000])
        ->and($dados->total)->toBe(-1000);
});

it('junta os gastos sem categoria em "Sem categoria"', function () {
    Lancamento::factory()->count(2)->for($this->usuario)->for($this->banco)->daCategoria(null)->create(['valor' => 700]);

    $dados = calcularCategorias($this->usuario);

    expect($dados->categorias)->toBe([
        ['slug' => null, 'nome' => 'Sem categoria', 'cor' => null, 'icone' => null, 'valor' => 1400, 'quantidade' => 2],
    ]);
});

it('ordena "Sem categoria" pelo valor, junto com as outras', function () {
    Lancamento::factory()->for($this->usuario)->for($this->banco)->daCategoria($this->mercado)->create(['valor' => 100]);
    Lancamento::factory()->for($this->usuario)->for($this->banco)->daCategoria(null)->create(['valor' => 900]);

    expect(array_keys(valoresPorNome(calcularCategorias($this->usuario))))->toBe(['Sem categoria', 'Mercado']);
});

it('desempata pelo nome', function () {
    Lancamento::factory()->for($this->usuario)->for($this->banco)->daCategoria($this->mercado)->create(['valor' => 500]);
    Lancamento::factory()->for($this->usuario)->for($this->banco)->daCategoria($this->lazer)->create(['valor' => 500]);

    expect(array_keys(valoresPorNome(calcularCategorias($this->usuario))))->toBe(['Lazer', 'Mercado']);
});

it('usa a competência e não a data', function () {
    $cartao = Cartao::factory()->for($this->usuario)->for($this->banco)->create(['dia_fechamento' => 28]);
    Lancamento::factory()->noCartao($cartao)->daCategoria($this->mercado)->create(['valor' => 100, 'data' => '2026-12-05']);
    Lancamento::factory()->noCartao($cartao)->daCategoria($this->lazer)->create(['valor' => 999, 'data' => '2026-12-29']);

    expect(valoresPorNome(calcularCategorias($this->usuario)))->toBe(['Mercado' => 100])
        ->and(valoresPorNome(calcularCategorias($this->usuario, '2027-01')))->toBe(['Lazer' => 999]);
});

it('lança exceção quando não há gastos no mês', function () {
    Lancamento::factory()->receita()->for($this->usuario)->for($this->banco)->create();

    calcularCategorias($this->usuario);
})->throws(LancamentosNaoEncontradosException::class);
