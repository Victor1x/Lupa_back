<?php

use App\Actions\Painel\CalcularCartoesAction;
use App\DTOs\Painel\{CartoesData, FiltroPainelData};
use App\Enums\Meio;
use App\Exceptions\Domain\CartoesNaoEncontradosException;
use App\Models\{Banco, Cartao, CartaoFinal, Lancamento, User};
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-15 12:00:00', 'America/Sao_Paulo'));
    $this->usuario = User::factory()->create();
    $this->banco   = Banco::factory()->create(['nome' => 'Nubank', 'slug' => 'nubank']);
    $this->cartao  = Cartao::factory()->for($this->usuario)->for($this->banco)->create(['limite' => 100000, 'dia_fechamento' => 28]);
});

function calcularCartoes(User $usuario, string $mes = '2026-12'): CartoesData
{
    return app(CalcularCartoesAction::class)->execute($usuario, new FiltroPainelData($mes));
}

it('soma a fatura de todos os números e das compras sem número', function () {
    $fisico  = CartaoFinal::factory()->for($this->cartao)->create(['final' => '1111']);
    $virtual = CartaoFinal::factory()->for($this->cartao)->virtual('Uber')->create(['final' => '2222']);

    Lancamento::factory()->comFinal($fisico)->create(['valor' => 1000, 'data' => '2026-12-05']);
    Lancamento::factory()->comFinal($virtual)->create(['valor' => 300, 'data' => '2026-12-06']);
    Lancamento::factory()->noCartao($this->cartao)->create(['valor' => 200, 'data' => '2026-12-07']);

    $card = calcularCartoes($this->usuario)->cartoes[0];

    expect($card['fatura'])->toBe(1500)
        ->and($card['sem_final'])->toBe(200)
        ->and($card['final_principal'])->toBe('1111')
        ->and($card['finais'])->toBe([
            ['id' => $fisico->id, 'final' => '1111', 'virtual' => false, 'apelido' => null, 'categoria' => null, 'valor' => 1000, 'percentual_da_fatura' => 66.7],
            ['id' => $virtual->id, 'final' => '2222', 'virtual' => true, 'apelido' => 'Uber', 'categoria' => null, 'valor' => 300, 'percentual_da_fatura' => 20.0],
        ]);
});

it('deixa fora o número sem compra no mês (decisão 1 da 20)', function () {
    $usado = CartaoFinal::factory()->for($this->cartao)->create(['final' => '1111']);
    CartaoFinal::factory()->for($this->cartao)->create(['final' => '9999']);
    Lancamento::factory()->comFinal($usado)->create(['valor' => 1000, 'data' => '2026-12-05']);

    expect(array_column(calcularCartoes($this->usuario)->cartoes[0]['finais'], 'valor', 'final'))
        ->toBe(['1111' => 1000]);
});

it('ignora o que não é compra no cartão', function () {
    Lancamento::factory()->noCartao($this->cartao)->create(['valor' => 1000, 'data' => '2026-12-05']);

    foreach (['receita', 'transferencia', 'guardado', 'pagamentoFatura', 'resgate'] as $estado) {
        Lancamento::factory()->{$estado}()->for($this->usuario)->for($this->banco)->create(['valor' => 9999]);
    }

    Lancamento::factory()->for($this->usuario)->for($this->banco)->create(['valor' => 9999, 'meio' => Meio::Debito]);
    Lancamento::factory()->for($this->usuario)->for($this->banco)->create(['valor' => 9999, 'meio' => Meio::Pix]);

    expect(calcularCartoes($this->usuario)->totalFaturas)->toBe(1000);
});

it('não conta o pagamento da fatura ligado ao próprio cartão', function () {
    Lancamento::factory()->noCartao($this->cartao)->create(['valor' => 1000, 'data' => '2026-12-05']);
    Lancamento::factory()->noCartao($this->cartao)->pagamentoFatura()->create(['valor' => 50000, 'data' => '2026-12-06']);
    Lancamento::factory()->noCartao($this->cartao)->receita()->create(['valor' => 7000, 'data' => '2026-12-07']);

    expect(calcularCartoes($this->usuario)->totalFaturas)->toBe(1000);
});

it('abate o estorno da fatura e do número', function () {
    $final = CartaoFinal::factory()->for($this->cartao)->create();
    Lancamento::factory()->comFinal($final)->create(['valor' => 5000, 'data' => '2026-12-05']);
    Lancamento::factory()->estorno(1500)->comFinal($final)->create(['data' => '2026-12-06']);

    $card = calcularCartoes($this->usuario)->cartoes[0];

    expect($card['fatura'])->toBe(3500)->and($card['finais'][0]['valor'])->toBe(3500);
});

it('mostra só os cartões com compra no mês', function () {
    Cartao::factory()->fechaNoDia(28)->for($this->usuario)->for($this->banco)->create(['nome' => 'Sem compra']);
    Lancamento::factory()->noCartao($this->cartao)->create(['valor' => 1000, 'data' => '2026-12-05']);

    expect(array_column(calcularCartoes($this->usuario)->cartoes, 'id'))->toBe([$this->cartao->id]);
});

it('avisa quando há compra sem número do cartão', function (int $quantidade, ?string $aviso) {
    Lancamento::factory()->comFinal(CartaoFinal::factory()->for($this->cartao)->create())->create(['valor' => 100, 'data' => '2026-12-05']);
    Lancamento::factory()->count($quantidade)->noCartao($this->cartao)->create(['valor' => 100, 'data' => '2026-12-05']);

    $card = calcularCartoes($this->usuario)->cartoes[0];

    expect($card['sem_final_quantidade'])->toBe($quantidade)->and($card['aviso'])->toBe($aviso);
})->with([
    'nenhuma' => [0, null],
    'uma'     => [1, '1 compra sem o número do cartão'],
    'duas'    => [2, '2 compras sem o número do cartão'],
]);

it('limita uso e disponível quando a fatura passa do limite', function () {
    Lancamento::factory()->noCartao($this->cartao)->create(['valor' => 150000, 'data' => '2026-12-05']);

    $card = calcularCartoes($this->usuario)->cartoes[0];

    expect($card['uso_limite'])->toBe(100.0)->and($card['disponivel'])->toBe(0);
});

it('não deixa a fatura negativa aumentar o limite', function () {
    Lancamento::factory()->estorno(2000)->noCartao($this->cartao)->create(['data' => '2026-12-05']);

    $card = calcularCartoes($this->usuario)->cartoes[0];

    expect($card['fatura'])->toBe(-2000)
        ->and($card['uso_limite'])->toBe(0.0)
        ->and($card['disponivel'])->toBe(100000);
});

it('arredonda o uso do limite com uma casa', function () {
    $this->cartao->update(['limite' => 300]);
    Lancamento::factory()->noCartao($this->cartao)->create(['valor' => 1, 'data' => '2026-12-05']);

    expect(calcularCartoes($this->usuario)->cartoes[0]['uso_limite'])->toBe(0.3);
});

it('ordena os cartões pelo banco e pelo nome, e os números do maior gasto para o menor', function () {
    $c6 = Banco::factory()->create(['nome' => 'C6 Bank', 'slug' => 'c6']);
    $b  = Cartao::factory()->fechaNoDia(28)->for($this->usuario)->for($this->banco)->create(['nome' => 'B']);
    $a  = Cartao::factory()->fechaNoDia(28)->for($this->usuario)->for($this->banco)->create(['nome' => 'A']);
    $c  = Cartao::factory()->fechaNoDia(28)->for($this->usuario)->for($c6)->create(['nome' => 'Z']);

    foreach ([$b, $a, $c] as $cartao) {
        Lancamento::factory()->noCartao($cartao)->create(['valor' => 100, 'data' => '2026-12-05']);
    }

    foreach ([['0001', 300, true], ['9999', 100, false], ['0002', 500, true]] as [$final, $valor, $virtual]) {
        $numero = CartaoFinal::factory()->for($a)->create(['final' => $final, 'virtual' => $virtual]);
        Lancamento::factory()->noCartao($a)->comFinal($numero)->create(['valor' => $valor, 'data' => '2026-12-05']);
    }

    $cartoes = calcularCartoes($this->usuario)->cartoes;

    expect(array_column($cartoes, 'nome'))->toBe(['Z', 'A', 'B'])
        ->and(array_column($cartoes[1]['finais'], 'final'))->toBe(['0002', '0001', '9999'])
        ->and($cartoes[1]['final_principal'])->toBe('9999');
});

it('usa a competência e não a data', function () {
    Lancamento::factory()->noCartao($this->cartao)->create(['valor' => 100, 'data' => '2026-12-05']);
    Lancamento::factory()->noCartao($this->cartao)->create(['valor' => 999, 'data' => '2026-12-29']);

    expect(calcularCartoes($this->usuario)->totalFaturas)->toBe(100)
        ->and(calcularCartoes($this->usuario, '2027-01')->totalFaturas)->toBe(999);
});

it('lança exceção quando não há compra no cartão no mês', function () {
    Lancamento::factory()->for($this->usuario)->for($this->banco)->create(['meio' => Meio::Pix]);

    calcularCartoes($this->usuario);
})->throws(CartoesNaoEncontradosException::class);

it('conta as faturas futuras e as parcelas no uso do limite', function () {
    Lancamento::factory()->noCartao($this->cartao)->create(['valor' => 10000, 'data' => '2026-12-05']);
    Lancamento::factory()->noCartao($this->cartao)->create(['valor' => 20000, 'data' => '2027-01-10']);

    $card = calcularCartoes($this->usuario)->cartoes[0];

    expect($card['fatura'])->toBe(10000)
        ->and($card['em_aberto'])->toBe(30000)
        ->and($card['disponivel'])->toBe(70000)
        ->and($card['uso_limite'])->toBe(30.0);
});

it('não conta fatura paga nem fatura de outro cartão no em aberto', function () {
    $outro = Cartao::factory()->fechaNoDia(28)->for($this->usuario)->for($this->banco)->create(['nome' => 'Outro']);
    Lancamento::factory()->noCartao($this->cartao)->create(['valor' => 10000, 'data' => '2026-11-10']);
    Lancamento::factory()->noCartao($this->cartao)->create(['valor' => 5000, 'data' => '2026-12-05']);
    Lancamento::factory()->noCartao($outro)->create(['valor' => 7000, 'data' => '2026-12-05']);
    Lancamento::factory()->pagaFatura($this->cartao, '2026-11')->create(['valor' => 10000]);

    $card = collect(calcularCartoes($this->usuario)->cartoes)->firstWhere('id', $this->cartao->id);

    expect($card['em_aberto'])->toBe(5000);
});
