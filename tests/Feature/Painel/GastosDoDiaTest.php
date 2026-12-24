<?php

use App\Models\{Banco, Cartao, Lancamento, User};

beforeEach(function () {
    $this->user   = User::factory()->create();
    $this->token  = tokenDeUsuario($this->user);
    $this->nubank = Banco::factory()->create(['slug' => 'nubank', 'nome' => 'Nubank']);
    $this->c6     = Banco::factory()->create(['slug' => 'c6', 'nome' => 'C6 Bank']);
    $this->cartao = Cartao::factory()->fechaNoDia(28)->for($this->user)->for($this->nubank)->create(['dia_vencimento' => 5]);

    $this->compra   = Lancamento::factory()->noCartao($this->cartao)->create(['data' => '2026-12-10', 'valor' => 2000, 'hora' => '12:30:00', 'descricao' => 'Mercado']);
    $this->pixCedo  = Lancamento::factory()->for($this->user)->for($this->c6)->create(['data' => '2026-12-10', 'valor' => 800, 'hora' => '09:00:00', 'descricao' => 'Padaria']);
    $this->pixTarde = Lancamento::factory()->for($this->user)->for($this->c6)->create(['data' => '2026-12-10', 'valor' => 300, 'hora' => '20:15:00', 'descricao' => 'Lanche']);
    $this->semHora  = Lancamento::factory()->for($this->user)->for($this->c6)->create(['data' => '2026-12-10', 'valor' => 100, 'hora' => null, 'descricao' => 'Tarifa']);
    Lancamento::factory()->for($this->user)->for($this->c6)->receita()->create(['data' => '2026-12-10', 'valor' => 5000]);
});

it('bloqueia sem autenticação', function () {
    $this->getJson('/v1/painel/gastos-do-dia?dia=2026-12-10')->assertUnauthorized();
});

it('lista o dia com o filtro, os subtotais e a ordem por hora (A1, A3)', function () {
    $resposta = $this->withToken($this->token)
        ->getJson('/v1/painel/gastos-do-dia?dia=2026-12-10&mes=2026-12&filtro=gastos')
        ->assertOk()
        ->assertJsonPath('data.dia', '2026-12-10')
        ->assertJsonPath('data.mes', '2026-12')
        ->assertJsonPath('data.total', 3200)
        ->assertJsonPath('data.subtotais', [
            ['grupo' => 'Débito e Pix', 'valor' => 1200],
            ['grupo' => 'Cartão de crédito', 'valor' => 2000],
        ]);

    expect(array_column($resposta->json('data.lancamentos'), 'descricao'))->toBe(['Lanche', 'Mercado', 'Padaria', 'Tarifa'])
        ->and($resposta->json('data.lancamentos.1.cartao.id'))->toBe($this->cartao->id);
});

it('usa a competência do gráfico: compra de cartão na fatura seguinte fica de fora', function () {
    Lancamento::factory()->noCartao($this->cartao)->create(['data' => '2026-12-28', 'valor' => 700, 'descricao' => 'Depois do fechamento']);

    $this->withToken($this->token)->getJson('/v1/painel/gastos-do-dia?dia=2026-12-28&mes=2026-12')
        ->assertOk()->assertJsonPath('data.total', 0)->assertJsonCount(0, 'data.lancamentos');

    $this->withToken($this->token)->getJson('/v1/painel/gastos-do-dia?dia=2026-12-28&mes=2027-01')
        ->assertOk()->assertJsonPath('data.total', 700)->assertJsonPath('data.lancamentos.0.descricao', 'Depois do fechamento');
});

it('dia sem nada volta 200 com a lista vazia (decisão 2)', function () {
    $this->withToken($this->token)
        ->getJson('/v1/painel/gastos-do-dia?dia=2026-12-11&mes=2026-12')
        ->assertOk()
        ->assertJsonPath('data.total', 0)
        ->assertJsonPath('data.subtotais', [])
        ->assertJsonPath('data.lancamentos', []);
});

it('filtra pelo banco e pelo filtro (A2)', function () {
    $this->withToken($this->token)->getJson('/v1/painel/gastos-do-dia?dia=2026-12-10&mes=2026-12&banco=nubank')
        ->assertOk()->assertJsonPath('data.total', 2000)->assertJsonCount(1, 'data.lancamentos');

    $this->withToken($this->token)->getJson('/v1/painel/gastos-do-dia?dia=2026-12-10&mes=2026-12&filtro=receitas')
        ->assertOk()->assertJsonPath('data.total', 5000)->assertJsonPath('data.subtotais.0.grupo', 'Receita');
});

it('não mostra lançamentos de outro usuário', function () {
    Lancamento::factory()->for($this->c6)->create(['data' => '2026-12-10', 'valor' => 99999]);

    $this->withToken($this->token)->getJson('/v1/painel/gastos-do-dia?dia=2026-12-10&mes=2026-12')
        ->assertOk()->assertJsonPath('data.total', 3200);
});

it('exige o dia no formato AAAA-MM-DD', function () {
    $this->withToken($this->token)->getJson('/v1/painel/gastos-do-dia?mes=2026-12')->assertUnprocessable()->assertJsonValidationErrors('dia');
    $this->withToken($this->token)->getJson('/v1/painel/gastos-do-dia?dia=10/12/2026')->assertUnprocessable()->assertJsonValidationErrors('dia');
});
