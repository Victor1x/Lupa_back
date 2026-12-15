<?php

use App\Actions\Pluggy\ImportarDividasDaPluggyAction;
use App\Models\{Banco, Conexao, Divida, User};
use App\Services\ConexaoService;
use Illuminate\Support\{Carbon, Str};
use Illuminate\Support\Facades\{Cache, Http};

beforeEach(function () {
    Cache::flush();
    Carbon::setTestNow(Carbon::parse('2026-12-15 12:00:00', 'America/Sao_Paulo'));
    $this->usuario = User::factory()->create();
    $this->nubank  = Banco::factory()->create(['slug' => 'nubank']);
    $this->conexao = Conexao::factory()->for($this->usuario)->create(['banco_id' => $this->nubank->id]);
});

function emprestimoDaPluggy(array $extra = []): array
{
    return array_replace_recursive([
        'id'                      => (string) Str::uuid(),
        'kind'                    => 'LOAN',
        'productName'             => 'Crédito Pessoal',
        'contractNumber'          => '1324926',
        'contractAmount'          => 25000.0,
        'firstInstallmentDueDate' => '2023-12-15T00:00:00.000Z',
        'installments'            => ['totalNumberOfInstallments' => 36, 'dueInstallments' => 32],
        'payments'                => [
            'contractOutstandingBalance' => 22350.75,
            'releases'                   => [
                ['paidDate' => '2024-02-15T00:00:00.000Z', 'paidAmount' => 870.0],
                ['paidDate' => '2024-03-15T00:00:00.000Z', 'paidAmount' => 880.42],
            ],
        ],
    ], $extra);
}

function emprestimosFalsos(array $emprestimos): void
{
    test()->emprestimosDaPluggy = $emprestimos;

    if (!isset(test()->pluggyLigada)) {
        test()->pluggyLigada = true;
        pluggyFalsa(['api.pluggy.ai/loans*' => fn () => Http::response(['results' => test()->emprestimosDaPluggy, 'page' => 1, 'totalPages' => 1])]);
    }
}

function importarDividas(Conexao $conexao): array
{
    return app(ImportarDividasDaPluggyAction::class)->execute($conexao->fresh());
}

it('o empréstimo vira dívida, em centavos, com a parcela do último pagamento', function () {
    $emprestimo = emprestimoDaPluggy();
    emprestimosFalsos([$emprestimo]);

    expect(importarDividas($this->conexao))->toMatchArray(['importadas' => 1, 'ignoradas' => 0]);
    expect(Divida::query()->sole())
        ->user_id->toBe($this->usuario->id)
        ->banco_id->toBe($this->nubank->id)
        ->conexao_id->toBe($this->conexao->id)
        ->pluggy_loan_id->toBe($emprestimo['id'])
        ->descricao->toBe('Crédito Pessoal')
        ->total->toBe(2500000)
        ->restante->toBe(2235075)
        ->parcela->toBe(88042)
        ->parcelas_restantes->toBe(32)
        ->dia_vencimento->toBe(15);
});

it('importa empréstimo, financiamento e parcelamento de fatura; ignora o cheque especial', function () {
    emprestimosFalsos([
        emprestimoDaPluggy(['kind' => 'LOAN', 'productName' => 'A']),
        emprestimoDaPluggy(['kind' => 'FINANCING', 'productName' => 'B']),
        emprestimoDaPluggy(['kind' => 'INVOICE_FINANCING', 'productName' => 'C']),
        emprestimoDaPluggy(['kind' => 'UNARRANGED_ACCOUNT_OVERDRAFT', 'productName' => 'D']),
    ]);

    expect(importarDividas($this->conexao))->toMatchArray(['importadas' => 3, 'ignoradas' => 1])
        ->and(Divida::query()->orderBy('descricao')->pluck('descricao')->all())->toBe(['A', 'B', 'C']);
});

it('sem pagamento, a parcela é o restante dividido pelas parcelas que faltam', function () {
    $semPagamento             = emprestimoDaPluggy(['installments' => ['dueInstallments' => 3]]);
    $semPagamento['payments'] = ['contractOutstandingBalance' => 1000.0, 'releases' => []];
    emprestimosFalsos([$semPagamento]);

    importarDividas($this->conexao);

    expect(Divida::query()->sole()->parcela)->toBe(33334);
});

it('sem saldo devedor, o contrato não é importado', function () {
    emprestimosFalsos([emprestimoDaPluggy(['payments' => ['contractOutstandingBalance' => null]])]);

    expect(importarDividas($this->conexao)['ignoradas'])->toBe(1)
        ->and(Divida::query()->count())->toBe(0);
});

it('quitado fica com restante e parcelas zerados', function () {
    emprestimosFalsos([emprestimoDaPluggy(['payments' => ['contractOutstandingBalance' => 0], 'installments' => ['dueInstallments' => 0]])]);

    importarDividas($this->conexao);

    expect(Divida::query()->sole())->restante->toBe(0)->parcelas_restantes->toBe(0);
});

it('saldo com juros acima do contratado: o total acompanha o saldo', function () {
    emprestimosFalsos([emprestimoDaPluggy(['contractAmount' => 1000.0, 'payments' => ['contractOutstandingBalance' => 1200.0]])]);

    importarDividas($this->conexao);

    expect(Divida::query()->sole())->total->toBe(120000)->restante->toBe(120000);
});

it('atualiza o saldo sem trocar a descrição que você editou', function () {
    $emprestimo = emprestimoDaPluggy();
    emprestimosFalsos([$emprestimo]);
    importarDividas($this->conexao);
    Divida::query()->sole()->update(['descricao' => 'Empréstimo do carro']);

    emprestimosFalsos([array_replace_recursive($emprestimo, ['payments' => ['contractOutstandingBalance' => 21000.0], 'installments' => ['dueInstallments' => 31]])]);

    expect(importarDividas($this->conexao))->toMatchArray(['atualizadas' => 1, 'importadas' => 0]);
    expect(Divida::query()->sole())->descricao->toBe('Empréstimo do carro')->restante->toBe(2100000)->parcelas_restantes->toBe(31);
});

it('descrição repetida ganha o número do contrato', function () {
    Divida::factory()->for($this->usuario)->create(['descricao' => 'Crédito Pessoal', 'total' => 100000, 'restante' => 50000, 'parcelas_restantes' => 5]);
    emprestimosFalsos([emprestimoDaPluggy()]);

    importarDividas($this->conexao);

    expect(Divida::query()->whereNotNull('pluggy_loan_id')->sole()->descricao)->toBe('Crédito Pessoal 1324926');
});

it('liga a dívida digitada à mão no mesmo banco com o mesmo total', function () {
    $manual = Divida::factory()->for($this->usuario)->create(['banco_id' => $this->nubank->id, 'descricao' => 'Empréstimo', 'total' => 2500000, 'restante' => 2400000]);
    emprestimosFalsos([emprestimoDaPluggy()]);

    expect(importarDividas($this->conexao))->toMatchArray(['ligadas' => 1, 'importadas' => 0]);
    expect($manual->fresh())->pluggy_loan_id->not->toBeNull()->descricao->toBe('Empréstimo')->restante->toBe(2235075)
        ->and(Divida::query()->count())->toBe(1);
});

it('a apagada por você não volta', function () {
    emprestimosFalsos([emprestimoDaPluggy()]);
    importarDividas($this->conexao);
    Divida::query()->sole()->delete();

    importarDividas($this->conexao);

    expect(Divida::query()->count())->toBe(0);
});

it('contrato que sumiu da Pluggy: a dívida fica e é desligada', function () {
    emprestimosFalsos([emprestimoDaPluggy()]);
    importarDividas($this->conexao);

    emprestimosFalsos([]);

    expect(importarDividas($this->conexao)['desligadas'])->toBe(1);
    expect(Divida::query()->sole())->conexao_id->toBeNull()->pluggy_loan_id->toBeNull();
});

it('desconectar transforma as dívidas em manuais', function () {
    emprestimosFalsos([emprestimoDaPluggy()]);
    importarDividas($this->conexao);

    app(ConexaoService::class)->desligarDados($this->conexao);

    expect(Divida::query()->sole())->conexao_id->toBeNull()->pluggy_loan_id->toBeNull();
});

it('Pluggy fora do ar: lança e não mexe nas dívidas', function () {
    $ligada = Divida::factory()->for($this->usuario)->create(['banco_id' => $this->nubank->id, 'conexao_id' => $this->conexao->id, 'pluggy_loan_id' => 'contrato-1']);
    pluggyFalsa(['api.pluggy.ai/loans*' => Http::response([], 500)]);

    expect(fn () => importarDividas($this->conexao))->toThrow(App\Exceptions\Domain\PluggyIndisponivelException::class);
    expect($ligada->fresh()->pluggy_loan_id)->toBe('contrato-1');
});

it('404 da Pluggy (banco sem empréstimos) vira lista vazia', function () {
    pluggyFalsa(['api.pluggy.ai/loans*' => Http::response(['message' => 'item not found'], 404)]);

    expect(importarDividas($this->conexao)['importadas'])->toBe(0);
});
