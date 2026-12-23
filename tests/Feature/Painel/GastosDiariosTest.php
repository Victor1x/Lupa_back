<?php

use App\Models\{Banco, Cartao, Lancamento, User};

beforeEach(function () {
    $this->user   = User::factory()->create();
    $this->token  = tokenDeUsuario($this->user);
    $this->nubank = Banco::factory()->create(['slug' => 'nubank', 'nome' => 'Nubank']);
    $this->c6     = Banco::factory()->create(['slug' => 'c6', 'nome' => 'C6 Bank']);
    $this->cartao = Cartao::factory()->fechaNoDia(28)->for($this->user)->for($this->nubank)->create(['dia_vencimento' => 5]);

    Lancamento::factory()->for($this->user)->for($this->c6)->create(['data' => '2026-12-03', 'valor' => 1000]);
    Lancamento::factory()->noCartao($this->cartao)->create(['data' => '2026-12-10', 'valor' => 2000]);
    Lancamento::factory()->noCartao($this->cartao)->create(['data' => '2026-11-29', 'valor' => 500]);  // fatura de dezembro
    Lancamento::factory()->noCartao($this->cartao)->create(['data' => '2026-12-28', 'valor' => 700]);  // fatura de janeiro
    Lancamento::factory()->for($this->user)->for($this->c6)->receita()->create(['data' => '2026-12-05', 'valor' => 3000]);
});

it('bloqueia sem autenticação', function () {
    $this->getJson('/v1/painel/gastos-diarios')->assertUnauthorized();
});

it('mostra todos os dias do mês e as datas de fora que caíram nele (decisão 1)', function () {
    $dias = $this->withToken($this->token)
        ->getJson('/v1/painel/gastos-diarios?mes=2026-12&filtro=gastos')
        ->assertOk()
        ->assertJsonPath('data.mes', '2026-12')
        ->assertJsonPath('data.filtro', 'gastos')
        ->assertJsonPath('data.total', 3500)
        ->assertJsonPath('data.bancos', ['c6', 'nubank'])
        ->json('data.dias');

    expect($dias)->toHaveCount(32)
        ->and($dias[0])->toBe(['dia' => '2026-11-29', 'total' => 500, 'por_banco' => ['c6' => 0, 'nubank' => 500]])
        ->and($dias[1]['dia'])->toBe('2026-12-01')
        ->and($dias[31]['dia'])->toBe('2026-12-31')
        ->and(collect($dias)->firstWhere('dia', '2026-12-10')['por_banco'])->toBe(['c6' => 0, 'nubank' => 2000])
        ->and(collect($dias)->firstWhere('dia', '2026-12-28')['total'])->toBe(0);
});

it('a soma dos dias é a barra do mês em cada filtro (A1)', function (string $filtro) {
    $dia = $this->withToken($this->token)->getJson("/v1/painel/gastos-diarios?mes=2026-12&filtro={$filtro}")->assertOk();
    $mes = $this->withToken($this->token)->getJson("/v1/painel/gastos-mensais?mes=2026-12&filtro={$filtro}")->assertOk();

    expect($dia->json('data.total'))->toBe($mes->json('data.meses.11.total'))
        ->and(array_sum(array_column($dia->json('data.dias'), 'total')))->toBe($dia->json('data.total'));
})->with(['gastos', 'cartao', 'debito', 'receitas']);

it('filtra pelo banco (A2)', function () {
    $this->withToken($this->token)
        ->getJson('/v1/painel/gastos-diarios?mes=2026-12&banco=c6')
        ->assertOk()
        ->assertJsonPath('data.banco', 'c6')
        ->assertJsonPath('data.bancos', ['c6'])
        ->assertJsonPath('data.total', 1000)
        ->assertJsonCount(31, 'data.dias');
});

it('não mistura lançamentos de outro usuário', function () {
    $outro = Cartao::factory()->fechaNoDia(28)->for($this->nubank)->create();
    Lancamento::factory()->noCartao($outro)->create(['data' => '2026-12-10', 'valor' => 99999]);

    $this->withToken($this->token)->getJson('/v1/painel/gastos-diarios?mes=2026-12')->assertOk()->assertJsonPath('data.total', 3500);
});

it('devolve 404 quando o mês não tem nada no filtro', function () {
    $this->withToken($this->token)
        ->getJson('/v1/painel/gastos-diarios?mes=2026-06')
        ->assertNotFound()
        ->assertJsonPath('code', 'LANCAMENTOS_NAO_ENCONTRADOS');
});

it('recusa mês e filtro inválidos', function () {
    $this->withToken($this->token)->getJson('/v1/painel/gastos-diarios?mes=12-2026')->assertUnprocessable()->assertJsonValidationErrors('mes');
    $this->withToken($this->token)->getJson('/v1/painel/gastos-diarios?filtro=tudo')->assertUnprocessable()->assertJsonValidationErrors('filtro');
});
