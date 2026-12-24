<?php

use App\Enums\{Meio, Natureza};
use App\Services\ClassificarTransacaoService;

function classificar(array $extra, bool $doCartao = false): ?array
{
    return app(ClassificarTransacaoService::class)->classificar(transacaoDaPluggy($extra), $doCartao);
}

function pessoa(string $documento): array
{
    return ['documentNumber' => ['type' => 'CPF', 'value' => $documento]];
}

it('na conta, classifica natureza, meio e categoria', function (array $extra, Natureza $natureza, Meio $meio, ?string $categoria) {
    expect(classificar($extra))
        ->natureza->toBe($natureza)
        ->meio->toBe($meio)
        ->categoria->toBe($categoria);
})->with([
    'entrada vira receita'          => [['type' => 'CREDIT', 'category' => 'Salary'], Natureza::Receita, Meio::Outro, null],
    'resgate pela operação'         => [['type' => 'CREDIT', 'operationType' => 'RESGATE_APLIC_FINANCEIRA'], Natureza::Resgate, Meio::Outro, null],
    'resgate pela categoria'        => [['type' => 'CREDIT', 'category' => 'Fixed income'], Natureza::Resgate, Meio::Outro, null],
    'mesmo CPF dos dois lados'      => [['paymentData' => ['paymentMethod' => 'PIX', 'payer' => pessoa('123.456.789-00'), 'receiver' => pessoa('12345678900')]], Natureza::EntreContas, Meio::Pix, null],
    'mesma instituição'             => [['type' => 'CREDIT', 'operationType' => 'TRANSFERENCIA_MESMA_INSTITUICAO'], Natureza::EntreContas, Meio::Outro, null],
    'categoria de mesma pessoa'     => [['category' => 'Same person transfer - PIX'], Natureza::EntreContas, Meio::Outro, null],
    'aplicação pela categoria'      => [['category' => 'Automatic investment'], Natureza::Aplicacao, Meio::Outro, null],
    'pagamento de fatura'           => [['category' => 'Credit card payment', 'operationType' => 'BOLETO'], Natureza::PagamentoFatura, Meio::Boleto, null],
    'PIX para outra pessoa é gasto' => [['paymentData' => ['paymentMethod' => 'PIX', 'payer' => pessoa('1'), 'receiver' => pessoa('2')]], Natureza::Gasto, Meio::Pix, 'mercado'],
    'compra no débito'              => [['operationType' => 'CARTAO', 'category' => 'Eating out'], Natureza::Gasto, Meio::Debito, 'restaurantes'],
    'boleto'                        => [['operationType' => 'BOLETO', 'category' => 'Electricity'], Natureza::Gasto, Meio::Boleto, 'moradia'],
    'categoria sem par vira outros' => [['category' => 'Bank fees'], Natureza::Gasto, Meio::Outro, 'outros'],
    'sem categoria fica sem'        => [['category' => null], Natureza::Gasto, Meio::Outro, null],
]);

it('o valor da conta fica positivo, em centavos', function () {
    expect(classificar(['amount' => -75.555, 'type' => 'DEBIT'])['valor'])->toBe(7556)
        ->and(classificar(['amount' => 1200.1, 'type' => 'CREDIT'])['valor'])->toBe(120010);
});

it('ignora o agendamento da conta até ser pago', function () {
    expect(classificar(['status' => 'PENDING']))->toBeNull()
        ->and(classificar(['status' => 'POSTED']))->not->toBeNull();
});

it('no cartão, compra é gasto positivo e estorno é gasto negativo', function () {
    expect(classificar(['amount' => 120.0], doCartao: true))
        ->natureza->toBe(Natureza::Gasto)->meio->toBe(Meio::Cartao)->valor->toBe(12000)->categoria->toBe('mercado')
        ->and(classificar(['amount' => -30.0, 'type' => 'CREDIT', 'operationType' => 'ESTORNO'], doCartao: true))
        ->natureza->toBe(Natureza::Gasto)->valor->toBe(-3000);
});

it('no cartão, importa a compra pendente e ignora o pagamento da fatura', function () {
    expect(classificar(['status' => 'PENDING'], doCartao: true))->not->toBeNull()
        ->and(classificar(['amount' => -900.0, 'type' => 'CREDIT', 'operationType' => 'PAGAMENTO_FATURA'], doCartao: true))->toBeNull()
        ->and(classificar(['amount' => -900.0, 'type' => 'CREDIT', 'category' => 'Credit card payment'], doCartao: true))->toBeNull();
});

it('no cartão, ignora o pagamento da fatura reconhecido pela descrição', function (string $descricao) {
    expect(classificar(['amount' => -2925.44, 'type' => 'CREDIT', 'category' => null, 'description' => $descricao], doCartao: true))->toBeNull();
})->with([
    'texto do C6' => ['Inclusao de Pagamento Ciclo Corrente'],
    'maiúsculas'  => ['PAGAMENTO RECEBIDO'],
    'com acento'  => ['Pagaménto da fatura'],
]);

it('no cartão, estorno de verdade continua abatendo e compra com "pagamento" no nome continua compra', function () {
    expect(classificar(['amount' => -50.0, 'type' => 'CREDIT', 'description' => 'Estorno Tarifa Anuidade Diferenciada'], doCartao: true))
        ->natureza->toBe(Natureza::Gasto)->valor->toBe(-5000)
        ->and(classificar(['amount' => 30.0, 'description' => 'Pagamento online loja X'], doCartao: true))
        ->natureza->toBe(Natureza::Gasto)->valor->toBe(3000);
});

it('na conta, "pagamento" na descrição não muda nada', function () {
    expect(classificar(['amount' => -100.0, 'type' => 'DEBIT', 'category' => 'Credit card payment', 'description' => 'Pagamento de fatura']))
        ->natureza->toBe(Natureza::PagamentoFatura)
        ->and(classificar(['amount' => -40.0, 'type' => 'DEBIT', 'category' => 'Groceries', 'description' => 'Pagamento mercado']))
        ->natureza->toBe(Natureza::Gasto);
});

it('usa o valor convertido da compra em moeda estrangeira', function () {
    expect(classificar(['amount' => 10.0, 'currencyCode' => 'USD', 'amountInAccountCurrency' => 55.3], doCartao: true)['valor'])->toBe(5530);
});
