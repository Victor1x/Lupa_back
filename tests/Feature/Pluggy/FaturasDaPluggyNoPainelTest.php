<?php

use App\Actions\Pluggy\ImportarLancamentosDaPluggyAction;
use App\Models\{Banco, Cartao, Conexao, Conta, Fatura, Lancamento, User};
use App\Services\ConexaoService;
use Illuminate\Support\{Carbon, Str};

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-15 12:00:00', 'America/Sao_Paulo'));
    $this->usuario = User::factory()->create();
    $this->nubank  = Banco::factory()->create(['slug' => 'nubank']);
    $this->conexao = Conexao::factory()->for($this->usuario)->create(['banco_id' => $this->nubank->id]);
    $this->cartao  = Cartao::factory()->for($this->usuario)->for($this->nubank)->fechaNoDia(3)->create([
        'dia_vencimento' => 12, 'conexao_id' => $this->conexao->id, 'pluggy_account_id' => (string) Str::uuid(),
    ]);
    // Compras de novembro (competência 2026-12): o Lupa calcularia R$ 1.000,00.
    Lancamento::factory()->for($this->usuario)->noCartao($this->cartao)->create(['valor' => 100000, 'data' => '2026-11-20']);
    $this->token = tokenDeUsuario($this->usuario);
});

function faturaDe2026_12(): array
{
    return test()->withToken(test()->token)->getJson('/v1/painel/quanto-devo')->assertOk()->json('data.cartoes.0.faturas.0');
}

it('sem fatura do banco, a fatura continua calculada', function () {
    expect(faturaDe2026_12())->toMatchArray(['competencia' => '2026-12', 'valor' => 100000, 'restante' => 100000, 'origem' => 'calculada']);
});

it('com a fatura do banco, usa o total com juros e o vencimento real', function () {
    Fatura::factory()->for($this->cartao)->create(['competencia' => '2026-12', 'vencimento' => '2026-12-20', 'total' => 104500, 'encargos' => 4500]);

    expect(faturaDe2026_12())->toMatchArray([
        'competencia' => '2026-12', 'vencimento' => '2026-12-20', 'situacao' => 'fechada',
        'valor'       => 104500, 'pago' => 0, 'restante' => 104500, 'origem' => 'banco',
    ]);
});

it('atrasada pelo vencimento real', function () {
    Fatura::factory()->for($this->cartao)->create(['competencia' => '2026-12', 'vencimento' => '2026-12-12', 'total' => 100000]);

    expect(faturaDe2026_12()['situacao'])->toBe('atrasada');
});

it('paga no banco sai do quanto devo, mesmo sem o pagamento no Lupa', function () {
    Fatura::factory()->for($this->cartao)->create(['competencia' => '2026-12', 'total' => 100000, 'pago' => 100000]);
    Lancamento::factory()->for($this->usuario)->noCartao($this->cartao)->create(['valor' => 5000, 'data' => '2026-12-10']);

    $faturas = $this->withToken($this->token)->getJson('/v1/painel/quanto-devo')->assertOk()->json('data.cartoes.0.faturas');

    expect(array_column($faturas, 'competencia'))->not->toContain('2026-12');
});

it('o pago é o maior entre o banco e o Lupa, sem somar', function (int $pagoNoBanco, int $pagoNoLupa, int $restante) {
    Fatura::factory()->for($this->cartao)->create(['competencia' => '2026-12', 'vencimento' => '2026-12-20', 'total' => 100000, 'pago' => $pagoNoBanco]);
    Lancamento::factory()->for($this->usuario)->pagaFatura($this->cartao, '2026-12')->create(['banco_id' => $this->nubank->id, 'valor' => $pagoNoLupa, 'data' => '2026-12-10']);

    expect(faturaDe2026_12()['restante'])->toBe($restante);
})->with([
    'banco maior' => [60000, 40000, 40000],
    'Lupa maior'  => [30000, 40000, 60000],
    'iguais'      => [40000, 40000, 60000],
]);

it('o cartão manual continua calculado', function () {
    $manual = Cartao::factory()->for($this->usuario)->for($this->nubank)->fechaNoDia(3)->create(['dia_vencimento' => 12]);
    Lancamento::factory()->for($this->usuario)->noCartao($manual)->create(['valor' => 7000, 'data' => '2026-11-20']);
    Fatura::factory()->for($this->cartao)->create(['competencia' => '2026-12', 'total' => 104500]);

    $cartoes = collect($this->withToken($this->token)->getJson('/v1/painel/quanto-devo')->assertOk()->json('data.cartoes'))->keyBy('id');

    expect($cartoes[$manual->id]['faturas'][0])->toMatchArray(['valor' => 7000, 'origem' => 'calculada'])
        ->and($cartoes[$this->cartao->id]['faturas'][0])->toMatchArray(['valor' => 104500, 'origem' => 'banco']);
});

it('o pagamento importado liga à fatura pelo vencimento real', function () {
    $conta = Conta::factory()->for($this->usuario)->create([
        'banco_id' => $this->nubank->id, 'conexao_id' => $this->conexao->id, 'pluggy_account_id' => (string) Str::uuid(),
    ]);
    // Pelo cálculo, a fatura de 2026-12 venceria em 12/12 e a de 2027-01 em 12/01; o banco diz
    // que a de 2026-12 vence em 27/12. Um pagamento em 28/12 é da fatura de 2026-12.
    Fatura::factory()->for($this->cartao)->create(['competencia' => '2026-12', 'fechamento' => '2026-12-18', 'vencimento' => '2026-12-27', 'total' => 100000]);
    pluggyFalsa(['api.pluggy.ai/v2/transactions*' => fn ($r) => transacoesFalsas($r['accountId'] === $conta->pluggy_account_id
        ? [transacaoDaPluggy(['amount' => -1000.0, 'category' => 'Credit card payment', 'date' => '2026-12-28T00:00:00.000Z'])]
        : [])]);
    Carbon::setTestNow(Carbon::parse('2026-12-29 12:00:00', 'America/Sao_Paulo'));

    app(ImportarLancamentosDaPluggyAction::class)->execute($this->conexao->fresh());

    expect(Lancamento::query()->whereNotNull('fatura_cartao_id')->sole())
        ->fatura_cartao_id->toBe($this->cartao->id)
        ->fatura_competencia->toBe('2026-12');
});

it('desconectar apaga as faturas do banco e o painel volta a calcular', function () {
    Fatura::factory()->for($this->cartao)->create(['competencia' => '2026-12', 'total' => 104500]);

    app(ConexaoService::class)->desligarDados($this->conexao);

    expect(Fatura::query()->count())->toBe(0)
        ->and(faturaDe2026_12())->toMatchArray(['valor' => 100000, 'origem' => 'calculada']);
});
