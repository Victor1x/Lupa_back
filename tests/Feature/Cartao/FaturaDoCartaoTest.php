<?php

use App\Models\{Banco, Cartao, CartaoFinal, Fatura, Lancamento, User};

beforeEach(function () {
    $this->travelTo('2026-12-15 12:00:00');
    $this->user    = User::factory()->create();
    $this->token   = tokenDeUsuario($this->user);
    $this->nubank  = Banco::factory()->create(['slug' => 'nubank', 'nome' => 'Nubank']);
    $this->cartao  = Cartao::factory()->fechaNoDia(28)->for($this->user)->for($this->nubank)->create(['nome' => 'Nubank Ultravioleta', 'dia_vencimento' => 5]);
    $this->fisico  = CartaoFinal::factory()->for($this->cartao)->create(['final' => '4821']);
    $this->virtual = CartaoFinal::factory()->for($this->cartao)->virtual('Meu cartao')->create(['final' => '8700']);

    Lancamento::factory()->comFinal($this->virtual)->create(['data' => '2026-12-01', 'valor' => 1000]);
    Lancamento::factory()->comFinal($this->virtual)->create(['data' => '2026-12-12', 'valor' => 500]);
    Lancamento::factory()->comFinal($this->virtual)->estorno(200)->create(['data' => '2026-12-13']);
    Lancamento::factory()->comFinal($this->fisico)->create(['data' => '2026-12-05', 'valor' => 2000]);
    Lancamento::factory()->noCartao($this->cartao)->create(['data' => '2026-12-06', 'valor' => 300]);
    Lancamento::factory()->comFinal($this->fisico)->create(['data' => '2026-12-28', 'valor' => 999]); // fatura de janeiro
    Lancamento::factory()->pagaFatura($this->cartao, '2026-12')->create(['data' => '2026-12-14', 'valor' => 1500]);

    $this->url = "/v1/cartoes/{$this->cartao->id}/fatura";
});

it('bloqueia sem autenticação', function () {
    $this->getJson($this->url)->assertUnauthorized();
});

it('mostra a fatura do mês com período, resumo, números e compras (A4, A5, A6)', function () {
    $resposta = $this->withToken($this->token)
        ->getJson("{$this->url}?competencia=2026-12")
        ->assertOk()
        ->assertJsonPath('data.cartao', ['id' => $this->cartao->id, 'nome' => 'Nubank Ultravioleta', 'banco' => 'nubank', 'final_principal' => '4821'])
        ->assertJsonPath('data.competencia', '2026-12')
        ->assertJsonPath('data.situacao', 'aberta')
        ->assertJsonPath('data.inicio', '2026-11-28')
        ->assertJsonPath('data.fim', '2026-12-27')
        ->assertJsonPath('data.fechamento', '2026-12-28')
        ->assertJsonPath('data.vencimento', '2027-01-05')
        ->assertJsonPath('data.resumo', [
            'gastos'           => 3600,
            'total_banco'      => null,
            'credito_anterior' => 0,
            'pagamentos'       => [['data' => '2026-12-14', 'valor' => 1500]],
            'pago'             => 1500,
            'falta_pagar'      => 2100,
        ])
        ->assertJsonPath('data.por_numero', [
            ['id' => $this->fisico->id, 'final' => '4821', 'apelido' => null, 'virtual' => false, 'valor' => 2000],
            ['id' => $this->virtual->id, 'final' => '8700', 'apelido' => 'Meu cartao', 'virtual' => true, 'valor' => 1300],
            ['id' => null, 'final' => null, 'apelido' => null, 'virtual' => false, 'valor' => 300],
        ])
        ->assertJsonPath('data.final', null)
        ->assertJsonPath('data.competencias', ['2026-12', '2027-01']);

    expect(array_column($resposta->json('data.lancamentos'), 'data'))->toBe(['2026-12-13', '2026-12-12', '2026-12-06', '2026-12-05', '2026-12-01']);
});

it('com um número, a lista traz só as compras dele e o resumo continua da fatura inteira (A7)', function () {
    $this->withToken($this->token)
        ->getJson("{$this->url}?competencia=2026-12&final={$this->virtual->id}")
        ->assertOk()
        ->assertJsonPath('data.final', $this->virtual->id)
        ->assertJsonCount(3, 'data.lancamentos')
        ->assertJsonPath('data.resumo.gastos', 3600)
        ->assertJsonCount(3, 'data.por_numero');
});

it('com a fatura do banco, usa o total, o fechamento e o vencimento dela', function () {
    Fatura::factory()->for($this->cartao)->create(['competencia' => '2026-12', 'fechamento' => '2026-12-26', 'vencimento' => '2027-01-04', 'total' => 4000, 'pago' => 0]);

    $this->withToken($this->token)
        ->getJson("{$this->url}?competencia=2026-12")
        ->assertOk()
        ->assertJsonPath('data.resumo.total_banco', 4000)
        ->assertJsonPath('data.resumo.falta_pagar', 2500)
        ->assertJsonPath('data.fechamento', '2026-12-26')
        ->assertJsonPath('data.fim', '2026-12-25')
        ->assertJsonPath('data.vencimento', '2027-01-04')
        ->assertJsonPath('data.situacao', 'fechada');
});

it('mostra o pago a mais da fatura anterior do banco como crédito (back 23)', function (?array $anterior, int $credito) {
    if ($anterior !== null) {
        Fatura::factory()->for($this->cartao)->create(['competencia' => '2026-11', 'fechamento' => '2026-11-28', 'vencimento' => '2026-12-05', ...$anterior]);
    }

    $this->withToken($this->token)
        ->getJson("{$this->url}?competencia=2026-12")
        ->assertOk()
        ->assertJsonPath('data.resumo.credito_anterior', $credito)
        ->assertJsonPath('data.resumo.gastos', 3600)
        ->assertJsonPath('data.resumo.total_banco', null)
        ->assertJsonPath('data.resumo.falta_pagar', 2100);
})->with([
    'paga a mais'          => [['total' => 391607, 'pago' => 419307], 27700],
    'paga exata'           => [['total' => 391607, 'pago' => 391607], 0],
    'paga a menos'         => [['total' => 511310, 'pago' => 476774], 0],
    'sem fatura importada' => [null, 0],
]);

it('a situação segue a data de hoje (A6)', function () {
    $this->withToken($this->token)->getJson("{$this->url}?competencia=2027-01")->assertOk()->assertJsonPath('data.situacao', 'futura');

    $this->travelTo('2027-01-02 12:00:00');
    $this->withToken($this->token)->getJson("{$this->url}?competencia=2026-12")->assertOk()->assertJsonPath('data.situacao', 'fechada');

    $this->travelTo('2027-01-10 12:00:00');
    $this->withToken($this->token)->getJson("{$this->url}?competencia=2026-12")->assertOk()->assertJsonPath('data.situacao', 'atrasada');
});

it('sem competência, mostra a do mês atual', function () {
    $this->withToken($this->token)->getJson($this->url)->assertOk()->assertJsonPath('data.competencia', '2026-12');
});

it('devolve 404 para o cartão de outro usuário (A8)', function () {
    $outro = Cartao::factory()->for($this->nubank)->create();

    $this->withToken($this->token)->getJson("/v1/cartoes/{$outro->id}/fatura")->assertNotFound();
});

it('recusa número de outro cartão e competência inválida', function () {
    $deOutro = CartaoFinal::factory()->for(Cartao::factory()->for($this->user)->for($this->nubank))->create();

    $this->withToken($this->token)->getJson("{$this->url}?final={$deOutro->id}")->assertUnprocessable()->assertJsonPath('code', 'FINAL_DE_OUTRO_CARTAO');
    $this->withToken($this->token)->getJson("{$this->url}?competencia=2026-13")->assertUnprocessable()->assertJsonValidationErrors('competencia');
});
