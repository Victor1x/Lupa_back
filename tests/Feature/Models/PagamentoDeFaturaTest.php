<?php

use App\Exceptions\Domain\PagamentoDeFaturaInvalidoException;
use App\Models\{Cartao, Lancamento, User};

beforeEach(function () {
    $this->cartao = Cartao::factory()->for(User::factory())->create();
});

it('aceita o pagamento ligado à fatura do próprio cartão', function () {
    $pagamento = Lancamento::factory()->pagaFatura($this->cartao, '2026-12')->create();

    expect($pagamento->fatura_cartao_id)->toBe($this->cartao->id)
        ->and($pagamento->fatura_competencia)->toBe('2026-12')
        ->and($pagamento->cartao_id)->toBeNull();
});

it('aceita pagamento de fatura sem a fatura indicada', function () {
    expect(Lancamento::factory()->pagamentoFatura()->create()->fatura_cartao_id)->toBeNull();
});

it('recusa o pagamento com dados que não batem', function (Closure $estado, string $mensagem) {
    expect(fn () => $estado($this->cartao)->create())
        ->toThrow(PagamentoDeFaturaInvalidoException::class, $mensagem);
})->with([
    'só o cartão'          => [fn (Cartao $c) => Lancamento::factory()->pagaFatura($c, '2026-12')->state(['fatura_competencia' => null]), 'Informe o cartão e o mês da fatura paga.'],
    'só o mês'             => [fn (Cartao $c) => Lancamento::factory()->pagamentoFatura()->state(['fatura_competencia' => '2026-12']), 'Informe o cartão e o mês da fatura paga.'],
    'num gasto'            => [fn (Cartao $c) => Lancamento::factory()->pagaFatura($c, '2026-12')->gasto(), 'Só pagamento de fatura pode indicar a fatura paga.'],
    'mês em outro formato' => [fn (Cartao $c) => Lancamento::factory()->pagaFatura($c, '12/2026'), 'O mês da fatura paga deve estar no formato AAAA-MM.'],
    'cartão de outro'      => [fn (Cartao $c) => Lancamento::factory()->pagaFatura($c, '2026-12')->state(['user_id' => User::factory()]), 'Este cartão não é seu.'],
]);

it('responde 422 com o código do erro', function () {
    $resposta = (new PagamentoDeFaturaInvalidoException('Este cartão não é seu.'))->render();

    expect($resposta->getStatusCode())->toBe(422)
        ->and($resposta->getData(true))->toBe(['message' => 'Este cartão não é seu.', 'code' => 'PAGAMENTO_DE_FATURA_INVALIDO']);
});
