<?php

use App\Actions\Pluggy\ImportarFaturasDaPluggyAction;
use App\Models\{Banco, Cartao, Conexao, Fatura, Lancamento, User};
use Illuminate\Http\Client\Request;
use Illuminate\Support\{Carbon, Str};
use Illuminate\Support\Facades\{Cache, Http};

beforeEach(function () {
    Cache::flush();
    Carbon::setTestNow(Carbon::parse('2026-12-15 12:00:00', 'America/Sao_Paulo'));
    $this->usuario = User::factory()->create();
    $this->nubank  = Banco::factory()->create(['slug' => 'nubank']);
    $this->conexao = Conexao::factory()->for($this->usuario)->create(['banco_id' => $this->nubank->id]);
    $this->cartao  = Cartao::factory()->for($this->usuario)->for($this->nubank)->fechaNoDia(1)->create([
        'dia_vencimento' => 10, 'conexao_id' => $this->conexao->id, 'pluggy_account_id' => (string) Str::uuid(),
    ]);
});

function faturaDaPluggy(array $extra = []): array
{
    return array_replace_recursive([
        'id'                   => (string) Str::uuid(),
        'dueDate'              => '2026-12-12T00:00:00.000Z',
        'billClosingDate'      => '2026-12-03T00:00:00.000Z',
        'totalAmount'          => 1250.35,
        'minimumPaymentAmount' => 187.55,
        'financeCharges'       => [['type' => 'IOF', 'amount' => 20.5], ['type' => 'LATE_PAYMENT_FEE', 'amount' => 5.4]],
        'payments'             => [],
    ], $extra);
}

function faturasFalsas(array $faturas): void
{
    pluggyFalsa(['api.pluggy.ai/bills*' => Http::response(['results' => $faturas, 'page' => 1, 'totalPages' => 1])]);
}

function importarFaturas(Conexao $conexao): array
{
    return app(ImportarFaturasDaPluggyAction::class)->execute($conexao->fresh());
}

it('grava a fatura em centavos, no mês do fechamento', function () {
    faturasFalsas([faturaDaPluggy(['payments' => [['amount' => 100.0], ['amount' => 50.5]]])]);

    expect(importarFaturas($this->conexao)['faturas'])->toBe(1);
    expect(Fatura::query()->sole())
        ->cartao_id->toBe($this->cartao->id)
        ->competencia->toBe('2026-12')
        ->total->toBe(125035)
        ->minimo->toBe(18755)
        ->encargos->toBe(2590)
        ->pago->toBe(15050)
        ->and(Fatura::query()->sole()->vencimento->toDateString())->toBe('2026-12-12');

    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'bills') && $r['accountId'] === $this->cartao->pluggy_account_id);
});

it('é idempotente pelo id da fatura', function () {
    $fatura = faturaDaPluggy();
    faturasFalsas([$fatura, $fatura]);

    importarFaturas($this->conexao);
    importarFaturas($this->conexao);

    expect(Fatura::query()->count())->toBe(1);
});

it('duas faturas no mesmo mês: fica a de vencimento mais recente', function () {
    faturasFalsas([
        faturaDaPluggy(['dueDate' => '2026-12-12T00:00:00.000Z', 'totalAmount' => 100.0]),
        faturaDaPluggy(['dueDate' => '2026-12-14T00:00:00.000Z', 'totalAmount' => 200.0]),
        faturaDaPluggy(['dueDate' => '2026-12-10T00:00:00.000Z', 'totalAmount' => 300.0]),
    ]);

    importarFaturas($this->conexao);

    expect(Fatura::query()->sole()->total)->toBe(20000);
});

it('fatura que fecha num mês e vence no seguinte fica no mês do fechamento', function () {
    faturasFalsas([faturaDaPluggy(['billClosingDate' => '2026-12-28T00:00:00.000Z', 'dueDate' => '2027-01-05T00:00:00.000Z'])]);

    importarFaturas($this->conexao);

    expect(Fatura::query()->sole()->competencia)->toBe('2026-12');
});

it('sem data de fechamento, o mês sai do vencimento', function () {
    faturasFalsas([faturaDaPluggy(['billClosingDate' => null, 'dueDate' => '2027-01-10T00:00:00.000Z'])]);

    importarFaturas($this->conexao);

    expect(Fatura::query()->sole()->competencia)->toBe('2027-01');
});

it('os dias do cartão passam a ser os da fatura mais recente e o mês das compras é recalculado', function () {
    $compra = Lancamento::factory()->for($this->usuario)->noCartao($this->cartao)->create(['data' => '2026-12-02']);
    expect($compra->competencia)->toBe('2027-01');

    faturasFalsas([
        faturaDaPluggy(['billClosingDate' => '2026-11-03T00:00:00.000Z', 'dueDate' => '2026-11-12T00:00:00.000Z']),
        faturaDaPluggy(['billClosingDate' => '2026-12-03T00:00:00.000Z', 'dueDate' => '2026-12-12T00:00:00.000Z']),
    ]);

    expect(importarFaturas($this->conexao)['recalculados'])->toBe(1);
    expect($this->cartao->fresh())
        ->dia_fechamento->toBe(3)
        ->dia_vencimento->toBe(12)
        ->fechamento_do_banco->toBeTrue()
        ->vencimento_do_banco->toBeTrue()
        ->and($compra->fresh()->competencia)->toBe('2026-12');
});

it('fatura importada recalcula as compras do período dela, mesmo antigas (correção 19)', function () {
    $this->cartao->update(['dia_fechamento' => 3]);
    // Pelo cadastro (dia 3), 04/10 é da fatura de novembro; a fatura real fechou em 05/10.
    $compra = Lancamento::factory()->for($this->usuario)->noCartao($this->cartao)->create(['data' => '2026-10-04']);
    expect($compra->competencia)->toBe('2026-11');

    faturasFalsas([
        faturaDaPluggy(['billClosingDate' => '2026-10-05T00:00:00.000Z', 'dueDate' => '2026-10-12T00:00:00.000Z']),
        faturaDaPluggy(['billClosingDate' => '2026-11-03T00:00:00.000Z', 'dueDate' => '2026-11-12T00:00:00.000Z']),
        faturaDaPluggy(),
    ]);

    expect(importarFaturas($this->conexao)['recalculados'])->toBe(1)
        ->and($this->cartao->fresh()->dia_fechamento)->toBe(3)
        ->and($compra->fresh()->competencia)->toBe('2026-10');
});

it('a fatura que sumiu da Pluggy é mantida', function () {
    Fatura::factory()->for($this->cartao)->create(['competencia' => '2026-10']);
    faturasFalsas([]);

    importarFaturas($this->conexao);

    expect(Fatura::query()->count())->toBe(1);
});

it('só lê as faturas de cartões ligados', function () {
    $this->cartao->update(['conexao_id' => null, 'pluggy_account_id' => null]);
    faturasFalsas([faturaDaPluggy()]);

    importarFaturas($this->conexao);

    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'bills'));
});

it('Pluggy fora do ar: lança e não grava nada', function () {
    pluggyFalsa(['api.pluggy.ai/bills*' => Http::response([], 500)]);

    expect(fn () => importarFaturas($this->conexao))->toThrow(App\Exceptions\Domain\PluggyIndisponivelException::class);
    expect(Fatura::query()->count())->toBe(0);
});

it('404 da Pluggy (cartão sem faturas no banco) vira lista vazia', function () {
    pluggyFalsa(['api.pluggy.ai/bills*' => Http::response(['message' => 'Account not found'], 404)]);

    expect(importarFaturas($this->conexao)['faturas'])->toBe(0);
});
