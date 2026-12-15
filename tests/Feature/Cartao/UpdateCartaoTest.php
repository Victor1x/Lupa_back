<?php

use App\Models\{Banco, Cartao, CartaoFinal, Lancamento, User};
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-15 12:00:00', 'America/Sao_Paulo'));
    $this->usuario = User::factory()->create();
    $this->nubank  = Banco::factory()->create(['slug' => 'nubank']);
    $this->cartao  = Cartao::factory()->for($this->usuario)->for($this->nubank)->create([
        'nome' => 'Nubank', 'limite' => 100000, 'dia_fechamento' => 28, 'dia_vencimento' => 6,
    ]);
});

it('bloqueia sem autenticação', function () {
    $this->patchJson("/v1/cartoes/{$this->cartao->id}", ['limite' => 1])->assertUnauthorized();
});

it('muda só os campos enviados', function () {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->patchJson("/v1/cartoes/{$this->cartao->id}", ['nome' => 'Roxinho', 'limite' => 0])
        ->assertOk()
        ->assertJsonPath('data.nome', 'Roxinho')
        ->assertJsonPath('data.limite', 0)
        ->assertJsonPath('data.dia_fechamento', 28)
        ->assertJsonPath('data.dia_vencimento', 6)
        ->assertJsonMissingPath('meta');

    expect($this->cartao->fresh())->nome->toBe('Roxinho')->limite->toBe(0);
});

it('mudar o fechamento recalcula o mês das compras recentes e diz quantas mudaram', function () {
    $dezembro = Lancamento::factory()->noCartao($this->cartao)->create(['data' => '2026-12-10']);
    $comeco   = Lancamento::factory()->noCartao($this->cartao)->create(['data' => '2026-12-03']);
    $antiga   = Lancamento::factory()->noCartao($this->cartao)->create(['data' => '2026-10-20']);
    expect([$dezembro->competencia, $comeco->competencia, $antiga->competencia])->toBe(['2026-12', '2026-12', '2026-10']);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->patchJson("/v1/cartoes/{$this->cartao->id}", ['dia_fechamento' => 5])
        ->assertOk()
        ->assertJsonPath('data.dia_fechamento', 5)
        ->assertJsonPath('meta.recalculados', 1);

    expect($dezembro->fresh()?->competencia)->toBe('2027-01')
        ->and($comeco->fresh()?->competencia)->toBe('2026-12')
        ->and($antiga->fresh()?->competencia)->toBe('2026-10');
});

it('o mesmo fechamento não recalcula nada', function () {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->patchJson("/v1/cartoes/{$this->cartao->id}", ['dia_fechamento' => 28])
        ->assertOk()
        ->assertJsonMissingPath('meta');
});

it('mudar o limite muda o uso do limite no painel', function () {
    Lancamento::factory()->noCartao($this->cartao)->create(['data' => '2026-12-10', 'valor' => 50000]);
    $token = tokenDeUsuario($this->usuario);

    $this->withToken($token)->getJson('/v1/painel/cartoes?mes=2026-12')->assertJsonPath('data.cartoes.0.uso_limite', 50);

    $this->withToken($token)->patchJson("/v1/cartoes/{$this->cartao->id}", ['limite' => 200000])->assertOk();

    $this->withToken($token)->getJson('/v1/painel/cartoes?mes=2026-12')->assertJsonPath('data.cartoes.0.uso_limite', 25);
});

it('recusa mudar o banco e os números pelo PATCH', function (array $corpo, string $campo, string $mensagem) {
    Banco::factory()->create(['slug' => 'c6']);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->patchJson("/v1/cartoes/{$this->cartao->id}", $corpo)
        ->assertUnprocessable()
        ->assertJsonPath("errors.{$campo}.0", $mensagem);

    expect($this->cartao->fresh()?->banco_id)->toBe($this->nubank->id);
})->with([
    'banco'  => [['banco' => 'c6'], 'banco', 'O banco do cartão não muda: para trocar, cadastre outro cartão.'],
    'finais' => [['finais' => [['final' => '1234']]], 'finais', 'Os números são cadastrados em /v1/cartoes/{id}/finais.'],
]);

it('vale sobre o resultado final: vencimento igual ao fechamento gravado', function (array $corpo) {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->patchJson("/v1/cartoes/{$this->cartao->id}", $corpo)
        ->assertUnprocessable()
        ->assertJsonPath('errors.dia_vencimento.0', 'O dia de vencimento não pode ser igual ao dia de fechamento.');
})->with([
    'só o vencimento' => [['dia_vencimento' => 28]],
    'só o fechamento' => [['dia_fechamento' => 6]],
]);

it('recusa nome repetido no mesmo banco, mas aceita o próprio nome', function () {
    Cartao::factory()->for($this->usuario)->for($this->nubank)->create(['nome' => 'Outro']);
    $token = tokenDeUsuario($this->usuario);

    $this->withToken($token)->patchJson("/v1/cartoes/{$this->cartao->id}", ['nome' => 'Outro'])->assertUnprocessable()->assertJsonValidationErrors('nome');
    $this->withToken($token)->patchJson("/v1/cartoes/{$this->cartao->id}", ['nome' => 'Nubank'])->assertOk();
});

it('responde 404 para cartão de outro usuário, sem mudar nada', function () {
    $deOutro = Cartao::factory()->create(['limite' => 100]);
    CartaoFinal::factory()->for($deOutro)->create();

    $this->withToken(tokenDeUsuario($this->usuario))
        ->patchJson("/v1/cartoes/{$deOutro->id}", ['limite' => 1, 'banco' => 'xyz'])
        ->assertNotFound()
        ->assertJsonPath('code', 'CARTAO_NAO_ENCONTRADO');

    expect($deOutro->fresh()?->limite)->toBe(100);
});

it('se o recálculo falhar, o fechamento não muda (transação)', function () {
    $compra = Lancamento::factory()->noCartao($this->cartao)->create(['data' => '2026-12-10']);
    Lancamento::saving(fn () => throw new RuntimeException('falhou no recálculo'));

    $this->withToken(tokenDeUsuario($this->usuario))
        ->patchJson("/v1/cartoes/{$this->cartao->id}", ['dia_fechamento' => 5])
        ->assertServerError();

    expect($this->cartao->fresh()?->dia_fechamento)->toBe(28)
        ->and($compra->fresh()?->competencia)->toBe('2026-12');
});
