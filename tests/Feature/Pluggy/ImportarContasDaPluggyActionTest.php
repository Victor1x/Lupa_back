<?php

use App\Actions\Pluggy\ImportarContasDaPluggyAction;
use App\Enums\TipoConta;
use App\Models\{Banco, Cartao, CartaoFinal, Conexao, Conta, Lancamento, User};
use Illuminate\Http\Client\Request;
use Illuminate\Support\{Carbon, Str};
use Illuminate\Support\Facades\{Cache, Http};

beforeEach(function () {
    Cache::flush();
    Carbon::setTestNow(Carbon::parse('2026-12-15 12:00:00', 'America/Sao_Paulo'));
    $this->usuario = User::factory()->create();
    $this->nubank  = Banco::factory()->create(['slug' => 'nubank', 'nome' => 'Nubank']);
    $this->conexao = Conexao::factory()->for($this->usuario)->create(['banco_id' => $this->nubank->id, 'conector_nome' => 'Nubank']);
});

function importar(Conexao $conexao): array
{
    return app(ImportarContasDaPluggyAction::class)->execute($conexao->fresh());
}

it('conta corrente, poupança e cartão viram conta e cartão do Lupa, em centavos', function () {
    $corrente = contaDaPluggy('CHECKING_ACCOUNT');
    $poupanca = contaDaPluggy('SAVINGS_ACCOUNT', ['balance' => 1000.5]);
    $cartao   = contaDaPluggy('CREDIT_CARD');
    pluggyFalsa(['api.pluggy.ai/accounts*' => contasFalsas([$corrente, $poupanca, $cartao])]);

    expect(importar($this->conexao))->toBe(['contas' => 2, 'cartoes' => 1, 'ignoradas' => 0]);

    expect(Conta::query()->where('tipo', TipoConta::Corrente)->sole())
        ->saldo->toBe(2154460)
        ->banco_id->toBe($this->nubank->id)
        ->conexao_id->toBe($this->conexao->id)
        ->pluggy_account_id->toBe($corrente['id'])
        ->and(Conta::query()->where('tipo', TipoConta::Poupanca)->sole()->saldo)->toBe(100050);

    expect(Cartao::query()->sole())
        ->nome->toBe('Cartão Black')
        ->limite->toBe(300000)
        ->dia_fechamento->toBe(3)
        ->dia_vencimento->toBe(12)
        ->fechamento_do_banco->toBeTrue()
        ->vencimento_do_banco->toBeTrue()
        ->and(CartaoFinal::query()->pluck('final')->all())->toBe(['8670']);

    Http::assertSent(fn (Request $r) => str_contains($r->url(), '/accounts?') && $r['itemId'] === $this->conexao->pluggy_item_id);
});

it('rodar de novo não duplica e atualiza saldo e limite', function () {
    $corrente = contaDaPluggy('CHECKING_ACCOUNT');
    $cartao   = contaDaPluggy('CREDIT_CARD');
    pluggyFalsa(['api.pluggy.ai/accounts*' => Http::sequence()
        ->push(['results' => [$corrente, $cartao], 'totalPages' => 1])
        ->push(['results' => [[...$corrente, 'balance' => 10.0], array_replace_recursive($cartao, ['creditData' => ['creditLimit' => 5000]])], 'totalPages' => 1])]);

    importar($this->conexao);
    importar($this->conexao);

    expect(Conta::query()->sole()->saldo)->toBe(1000)
        ->and(Cartao::query()->sole()->limite)->toBe(500000)
        ->and(CartaoFinal::query()->count())->toBe(1);
});

it('lê todas as páginas', function () {
    pluggyFalsa(['api.pluggy.ai/accounts*' => Http::sequence()
        ->push(['results' => [contaDaPluggy('CHECKING_ACCOUNT')], 'page' => 1, 'totalPages' => 2])
        ->push(['results' => [contaDaPluggy('CREDIT_CARD')], 'page' => 2, 'totalPages' => 2])]);

    expect(importar($this->conexao))->toBe(['contas' => 1, 'cartoes' => 1, 'ignoradas' => 0]);
    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'page=2'));
});

it('subtipo desconhecido é ignorado', function () {
    pluggyFalsa(['api.pluggy.ai/accounts*' => contasFalsas([contaDaPluggy('PAYMENT_ACCOUNT')])]);

    expect(importar($this->conexao))->toBe(['contas' => 0, 'cartoes' => 0, 'ignoradas' => 1])
        ->and(Conta::query()->count())->toBe(0);
});

it('conexão sem banco cria o banco a partir do conector e liga a conexão', function () {
    $this->conexao->update(['banco_id' => null, 'conector_nome' => 'Pluggy Bank']);
    pluggyFalsa(['api.pluggy.ai/accounts*' => contasFalsas([contaDaPluggy('CHECKING_ACCOUNT')])]);

    importar($this->conexao);

    $banco = Banco::query()->where('slug', 'pluggy-bank')->sole();
    expect($banco->nome)->toBe('Pluggy Bank')
        ->and($banco->cor)->toBe('#6B7280')
        ->and($this->conexao->fresh()->banco_id)->toBe($banco->id)
        ->and(Conta::query()->sole()->banco_id)->toBe($banco->id);
});

it('liga a conta manual do mesmo banco e tipo, sem duplicar', function () {
    $manual = Conta::factory()->for($this->usuario)->create(['banco_id' => $this->nubank->id, 'tipo' => TipoConta::Corrente, 'saldo' => 50]);
    $pluggy = contaDaPluggy('CHECKING_ACCOUNT');
    pluggyFalsa(['api.pluggy.ai/accounts*' => contasFalsas([$pluggy])]);

    importar($this->conexao);

    expect(Conta::query()->sole())
        ->id->toBe($manual->id)
        ->saldo->toBe(2154460)
        ->pluggy_account_id->toBe($pluggy['id']);
});

it('liga o cartão manual do mesmo banco com o mesmo número, sem duplicar nem trocar o nome', function () {
    $manual = Cartao::factory()->for($this->usuario)->create(['banco_id' => $this->nubank->id, 'nome' => 'Meu roxinho', 'dia_fechamento' => 28, 'dia_vencimento' => 6]);
    CartaoFinal::factory()->create(['cartao_id' => $manual->id, 'final' => '8670']);
    pluggyFalsa(['api.pluggy.ai/accounts*' => contasFalsas([contaDaPluggy('CREDIT_CARD')])]);

    importar($this->conexao);

    expect(Cartao::query()->sole())
        ->id->toBe($manual->id)
        ->nome->toBe('Meu roxinho')
        ->limite->toBe(300000)
        ->and(CartaoFinal::query()->count())->toBe(1);
});

it('outra conta do mesmo tipo no mesmo banco já ligada fica de fora; conta apagada não volta', function () {
    $ligada  = Conta::factory()->for($this->usuario)->create(['banco_id' => $this->nubank->id, 'tipo' => TipoConta::Corrente, 'conexao_id' => $this->conexao->id, 'pluggy_account_id' => (string) Str::uuid()]);
    $apagada = contaDaPluggy('SAVINGS_ACCOUNT');
    Conta::factory()->for($this->usuario)->create(['banco_id' => $this->nubank->id, 'tipo' => TipoConta::Poupanca, 'pluggy_account_id' => $apagada['id']])->delete();
    pluggyFalsa(['api.pluggy.ai/accounts*' => contasFalsas([
        contaDaPluggy('CHECKING_ACCOUNT', ['id' => $ligada->pluggy_account_id]),
        contaDaPluggy('CHECKING_ACCOUNT'),
        $apagada,
    ])]);

    expect(importar($this->conexao))->toBe(['contas' => 1, 'cartoes' => 0, 'ignoradas' => 2])
        ->and(Conta::query()->count())->toBe(1)
        ->and(Conta::onlyTrashed()->count())->toBe(1);
});

it('Open Finance sem data de fechamento: mantém o dia e ele continua editável', function () {
    pluggyFalsa(['api.pluggy.ai/accounts*' => contasFalsas([contaDaPluggy('CREDIT_CARD', ['creditData' => ['balanceCloseDate' => null]])])]);

    importar($this->conexao);

    expect(Cartao::query()->sole())
        ->dia_fechamento->toBe(1)
        ->fechamento_do_banco->toBeFalse()
        ->dia_vencimento->toBe(12)
        ->vencimento_do_banco->toBeTrue();
});

it('fechamento igual ao vencimento: o vencimento vai para o dia seguinte', function () {
    pluggyFalsa(['api.pluggy.ai/accounts*' => contasFalsas([contaDaPluggy('CREDIT_CARD', ['creditData' => ['balanceCloseDate' => '2026-12-31', 'balanceDueDate' => '2027-01-31']])])]);

    importar($this->conexao);

    expect(Cartao::query()->sole())->dia_fechamento->toBe(31)->dia_vencimento->toBe(1);
});

it('fechamento novo do banco recalcula o mês das compras', function () {
    $pluggy = contaDaPluggy('CREDIT_CARD', ['creditData' => ['balanceCloseDate' => '2026-12-28', 'balanceDueDate' => '2027-01-06']]);
    pluggyFalsa(['api.pluggy.ai/accounts*' => Http::sequence()
        ->push(['results' => [$pluggy], 'totalPages' => 1])
        ->push(['results' => [array_replace_recursive($pluggy, ['creditData' => ['balanceCloseDate' => '2026-12-05']])], 'totalPages' => 1])]);
    importar($this->conexao);
    $compra = Lancamento::factory()->noCartao(Cartao::query()->sole())->create(['data' => '2026-12-10']);
    expect($compra->competencia)->toBe('2026-12');

    importar($this->conexao);

    expect($compra->fresh()->competencia)->toBe('2027-01');
});

it('conta e cartão que sumiram da Pluggy ficam no Lupa, desligados', function () {
    $conta  = contaDaPluggy('CHECKING_ACCOUNT');
    $cartao = contaDaPluggy('CREDIT_CARD');
    pluggyFalsa(['api.pluggy.ai/accounts*' => Http::sequence()
        ->push(['results' => [$conta, $cartao], 'totalPages' => 1])
        ->push(['results' => [], 'totalPages' => 1])]);
    importar($this->conexao);

    importar($this->conexao);

    expect(Conta::query()->sole())->pluggy_account_id->toBeNull()->conexao_id->toBeNull()
        ->and(Cartao::query()->sole())->pluggy_account_id->toBeNull()->conexao_id->toBeNull()->fechamento_do_banco->toBeFalse();
});

it('nome de cartão repetido no banco ganha o número no fim', function () {
    Cartao::factory()->for($this->usuario)->create(['banco_id' => $this->nubank->id, 'nome' => 'Cartão Black']);
    pluggyFalsa(['api.pluggy.ai/accounts*' => contasFalsas([contaDaPluggy('CREDIT_CARD')])]);

    importar($this->conexao);

    expect(Cartao::query()->whereNotNull('pluggy_account_id')->sole()->nome)->toBe('Cartão Black 8670');
});

it('nunca grava o número inteiro do cartão, só os 4 últimos dígitos', function () {
    pluggyFalsa(['api.pluggy.ai/accounts*' => contasFalsas([contaDaPluggy('CREDIT_CARD', ['number' => '5502 1234 5678 8670'])])]);

    importar($this->conexao);

    expect(CartaoFinal::query()->sole()->final)->toBe('8670')
        ->and(json_encode(Cartao::query()->sole()->toArray()))->not->toContain('5502');
});

it('Pluggy fora do ar: nada muda', function () {
    pluggyFalsa(['api.pluggy.ai/accounts*' => Http::response([], 500)]);

    expect(fn () => importar($this->conexao))->toThrow(App\Exceptions\Domain\PluggyIndisponivelException::class);
    expect(Conta::query()->count())->toBe(0);
});

it('sem a data nesta sincronização, o cartão mantém o dia que já tinha', function () {
    $pluggy = contaDaPluggy('CREDIT_CARD', ['creditData' => ['balanceCloseDate' => '2026-12-28', 'balanceDueDate' => '2027-01-06']]);
    pluggyFalsa(['api.pluggy.ai/accounts*' => Http::sequence()
        ->push(['results' => [$pluggy], 'totalPages' => 1])
        ->push(['results' => [array_replace_recursive($pluggy, ['creditData' => ['balanceCloseDate' => null, 'balanceDueDate' => null]])], 'totalPages' => 1])]);

    importar($this->conexao);
    importar($this->conexao);

    expect(Cartao::query()->sole())->dia_fechamento->toBe(28)->dia_vencimento->toBe(6)->fechamento_do_banco->toBeTrue();
});
