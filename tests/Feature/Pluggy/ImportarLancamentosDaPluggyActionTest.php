<?php

use App\Actions\Pluggy\ImportarLancamentosDaPluggyAction;
use App\Enums\{Meio, Natureza, TipoConta};
use App\Models\{Banco, Cartao, CartaoFinal, Categoria, Conexao, Conta, Lancamento, User};
use App\Services\ConexaoService;
use Database\Seeders\CategoriaSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\{Carbon, Str};
use Illuminate\Support\Facades\{Cache, Http};

beforeEach(function () {
    Cache::flush();
    Carbon::setTestNow(Carbon::parse('2026-12-15 12:00:00', 'America/Sao_Paulo'));
    $this->seed(CategoriaSeeder::class);
    $this->usuario = User::factory()->create();
    $this->nubank  = Banco::factory()->create(['slug' => 'nubank', 'nome' => 'Nubank']);
    $this->conexao = Conexao::factory()->for($this->usuario)->create(['banco_id' => $this->nubank->id]);
    $this->conta   = Conta::factory()->for($this->usuario)->create([
        'banco_id'   => $this->nubank->id, 'tipo' => TipoConta::Corrente,
        'conexao_id' => $this->conexao->id, 'pluggy_account_id' => (string) Str::uuid(),
    ]);
    $this->cartao = Cartao::factory()->for($this->usuario)->for($this->nubank)->fechaNoDia(3)->create([
        'dia_vencimento' => 12, 'conexao_id' => $this->conexao->id, 'pluggy_account_id' => (string) Str::uuid(),
    ]);
});

/**
 * Responde o `/v2/transactions` conforme a conta pedida.
 *
 * @param array<string, list<array<string, mixed>>> $porConta
 */
function transacoesPorConta(array $porConta): void
{
    // O Http::fake guarda as respostas na ordem: a resposta lê o mapa atual, e uma
    // segunda chamada nesta mesma prova só troca o que a Pluggy devolve.
    $primeira                  = !isset(test()->transacoesDaPluggy);
    test()->transacoesDaPluggy = $porConta;

    if ($primeira) {
        pluggyFalsa(['api.pluggy.ai/v2/transactions*' => fn (Request $r) => transacoesFalsas(test()->transacoesDaPluggy[$r['accountId']] ?? [])]);
    }
}

function importarLancamentos(Conexao $conexao): array
{
    return app(ImportarLancamentosDaPluggyAction::class)->execute($conexao->fresh());
}

it('importa o gasto da conta em centavos, com categoria, origem e conexão', function () {
    $transacao = transacaoDaPluggy(['amount' => -75.5, 'paymentData' => ['paymentMethod' => 'PIX']]);
    transacoesPorConta([$this->conta->pluggy_account_id => [$transacao]]);

    expect(importarLancamentos($this->conexao))->toBe(['importados' => 1, 'ligados' => 0, 'atualizados' => 0, 'removidos' => 0]);

    $lancamento = Lancamento::query()->sole();
    expect($lancamento)
        ->pluggy_transaction_id->toBe($transacao['id'])
        ->conexao_id->toBe($this->conexao->id)
        ->banco_id->toBe($this->nubank->id)
        ->natureza->toBe(Natureza::Gasto)
        ->meio->toBe(Meio::Pix)
        ->valor->toBe(7550)
        ->descricao->toBe('Supermercado Bom Preço')
        ->competencia->toBe('2026-12')
        ->and($lancamento->data->toDateString())->toBe('2026-12-10')
        ->and($lancamento->categoria->slug)->toBe('mercado')
        ->and($this->conexao->fresh()->lancamentos_importados_em)->not->toBeNull();
});

it('converte a data e a hora de UTC para o fuso do negócio', function () {
    transacoesPorConta([$this->cartao->pluggy_account_id => [transacaoDaPluggy([
        'date' => '2026-12-10T02:30:00.000Z', 'creditCardMetadata' => ['transactionDateTime' => '2026-12-10T02:30:00.000Z'],
    ])]]);

    importarLancamentos($this->conexao);

    $lancamento = Lancamento::query()->sole();
    expect($lancamento->data->toDateString())->toBe('2026-12-09')
        ->and($lancamento->hora)->toStartWith('23:30');
});

it('lê 12 meses na primeira importação e 60 dias nas seguintes', function () {
    transacoesPorConta([]);

    importarLancamentos($this->conexao);
    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'v2/transactions') && $r['dateFrom'] === '2025-12-15');

    importarLancamentos($this->conexao);
    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'v2/transactions') && $r['dateFrom'] === '2026-10-16');
});

it('a releitura junta a parcela que tinha ficado em outra compra (correção 18)', function () {
    $compra   = ['purchaseDate' => '2026-09-11T22:58:09.000Z', 'totalInstallments' => 15];
    $id       = (string) Str::uuid();
    $caiu     = transacaoDaPluggy(['description' => 'MERCADOLIVRE*MERCADOLIVRE', 'amount' => 370.38, 'date' => '2026-11-12T00:00:00.000Z', 'creditCardMetadata' => [...$compra, 'installmentNumber' => 3]]);
    $pendente = transacaoDaPluggy(['id' => $id, 'description' => 'MERCADOLIVRE*MERC', 'amount' => 370.38, 'date' => '2027-01-09T00:00:00.000Z', 'creditCardMetadata' => [...$compra, 'installmentNumber' => 5], 'status' => 'PENDING']);
    transacoesPorConta([$this->cartao->pluggy_account_id => [$caiu, $pendente]]);
    importarLancamentos($this->conexao);
    // Simula o que ficou gravado com o uuid antigo (descrição inteira no uuid): outra compra.
    Lancamento::query()->where('pluggy_transaction_id', $id)->update(['parcelamento' => (string) Str::uuid()]);
    expect(Lancamento::query()->distinct()->count('parcelamento'))->toBe(2);

    importarLancamentos($this->conexao);

    expect(Lancamento::query()->distinct()->count('parcelamento'))->toBe(1)
        ->and(Lancamento::query()->where('pluggy_transaction_id', $id)->sole())->parcela->toBe(5)->parcelas->toBe(15);
});

it('depois da migration da correção 18, a próxima importação relê os 12 meses', function () {
    transacoesPorConta([]);
    importarLancamentos($this->conexao);
    expect($this->conexao->fresh()->lancamentos_importados_em)->not->toBeNull();

    (require database_path('migrations/2026_12_18_013726_reler_lancamentos_da_pluggy.php'))->up();

    expect($this->conexao->fresh()->lancamentos_importados_em)->toBeNull();
    importarLancamentos($this->conexao);
    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'v2/transactions') && $r['dateFrom'] === '2025-12-15');
    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'v2/transactions') && $r['dateFrom'] === '2026-10-16');
});

it('segue o cursor da Pluggy até o fim', function () {
    $conta = $this->conta->pluggy_account_id;
    pluggyFalsa(['api.pluggy.ai/v2/transactions*' => fn (Request $r) => match (true) {
        $r['accountId'] !== $conta => transacoesFalsas([]),
        isset($r['after'])         => transacoesFalsas([transacaoDaPluggy(['description' => 'Página 2'])]),
        default                    => transacoesFalsas([transacaoDaPluggy(['description' => 'Página 1'])], "?accountId={$conta}&after=cursor-1"),
    }]);

    importarLancamentos($this->conexao);

    expect(Lancamento::query()->orderBy('id')->pluck('descricao')->all())->toBe(['Página 1', 'Página 2']);
});

it('não duplica e atualiza só o que vem do banco', function () {
    $transacao = transacaoDaPluggy();
    transacoesPorConta([$this->conta->pluggy_account_id => [$transacao]]);
    importarLancamentos($this->conexao);
    Lancamento::query()->sole()->update(['descricao' => 'Mercado do mês', 'categoria_id' => null]);

    transacoesPorConta([$this->conta->pluggy_account_id => [[...$transacao, 'amount' => 80.0, 'date' => '2026-12-11T00:00:00.000Z']]]);

    expect(importarLancamentos($this->conexao))->toMatchArray(['importados' => 0, 'atualizados' => 1]);
    expect(Lancamento::query()->sole())
        ->valor->toBe(8000)
        ->descricao->toBe('Mercado do mês')
        ->categoria_id->toBeNull()
        ->and(Lancamento::query()->sole()->data->toDateString())->toBe('2026-12-11');
});

it('liga o lançamento digitado à mão (mesmo valor, data com até 1 dia) em vez de duplicar', function () {
    $manual = Lancamento::factory()->for($this->usuario)->create(['banco_id' => $this->nubank->id, 'valor' => 7550, 'data' => '2026-12-09', 'descricao' => 'Mercado']);
    $longe  = Lancamento::factory()->for($this->usuario)->create(['banco_id' => $this->nubank->id, 'valor' => 7550, 'data' => '2026-12-05']);
    transacoesPorConta([$this->conta->pluggy_account_id => [transacaoDaPluggy(['amount' => -75.5])]]);

    expect(importarLancamentos($this->conexao))->toMatchArray(['importados' => 0, 'ligados' => 1]);
    expect($manual->fresh())
        ->pluggy_transaction_id->not->toBeNull()
        ->conexao_id->toBe($this->conexao->id)
        ->descricao->toBe('Mercado')
        ->and($manual->fresh()->data->toDateString())->toBe('2026-12-10')
        ->and($longe->fresh()->pluggy_transaction_id)->toBeNull()
        ->and(Lancamento::query()->count())->toBe(2);
});

it('não liga lançamento manual de outro banco', function () {
    $c6 = Banco::factory()->create(['slug' => 'c6']);
    Lancamento::factory()->for($this->usuario)->create(['banco_id' => $c6->id, 'valor' => 7550, 'data' => '2026-12-10']);
    transacoesPorConta([$this->conta->pluggy_account_id => [transacaoDaPluggy(['amount' => -75.5])]]);

    expect(importarLancamentos($this->conexao))->toMatchArray(['importados' => 1, 'ligados' => 0]);
});

it('compra no cartão liga o cartão e o número; número novo vira virtual', function () {
    $fisico = CartaoFinal::factory()->for($this->cartao)->create(['final' => '8670', 'virtual' => false]);
    transacoesPorConta([$this->cartao->pluggy_account_id => [
        transacaoDaPluggy(['description' => 'Padaria', 'creditCardMetadata' => ['cardNumber' => 'xxxx8670']]),
        transacaoDaPluggy(['description' => 'Streaming', 'creditCardMetadata' => ['cardNumber' => '4321']]),
    ]]);

    importarLancamentos($this->conexao);

    $padaria   = Lancamento::query()->where('descricao', 'Padaria')->sole();
    $streaming = Lancamento::query()->where('descricao', 'Streaming')->sole();
    expect($padaria)->cartao_id->toBe($this->cartao->id)->cartao_final_id->toBe($fisico->id)->meio->toBe(Meio::Cartao)
        ->and($streaming->cartaoFinal)->final->toBe('4321')->virtual->toBeTrue();
});

it('gasto novo de um número com categoria entra nela; o resto segue a Pluggy (20)', function () {
    $transporte = Categoria::query()->where('slug', 'transporte')->firstOrFail();
    CartaoFinal::factory()->for($this->cartao)->virtual('Uber')->create(['final' => '8078', 'categoria_id' => $transporte->id]);
    transacoesPorConta([$this->cartao->pluggy_account_id => [
        transacaoDaPluggy(['description' => 'Corrida', 'amount' => 30.0, 'creditCardMetadata' => ['cardNumber' => '**** 8078']]),
        transacaoDaPluggy(['description' => 'Mercado', 'amount' => 50.0, 'creditCardMetadata' => ['cardNumber' => '**** 4321']]),
    ]]);

    importarLancamentos($this->conexao);

    expect(Lancamento::query()->where('descricao', 'Corrida')->value('categoria_id'))->toBe($transporte->id)
        ->and(Lancamento::query()->where('descricao', 'Mercado')->value('categoria_id'))->toBe(Categoria::query()->where('slug', 'mercado')->value('id'));
});

it('parcelas da mesma compra ficam no mesmo parcelamento', function () {
    $compra = ['purchaseDate' => '2026-10-20T00:00:00.000Z', 'totalInstallments' => 3];
    transacoesPorConta([$this->cartao->pluggy_account_id => [
        transacaoDaPluggy(['description' => 'Loja X 2/3', 'amount' => 100.0, 'date' => '2026-11-20T00:00:00.000Z', 'creditCardMetadata' => [...$compra, 'installmentNumber' => 2]]),
        transacaoDaPluggy(['description' => 'Loja X 3/3', 'amount' => 100.0, 'date' => '2026-12-20T00:00:00.000Z', 'creditCardMetadata' => [...$compra, 'installmentNumber' => 3], 'status' => 'PENDING']),
        transacaoDaPluggy(['description' => 'Loja Y 1/2', 'amount' => 50.0, 'creditCardMetadata' => ['purchaseDate' => '2026-12-01', 'totalInstallments' => 2, 'installmentNumber' => 1]]),
    ]]);

    importarLancamentos($this->conexao);

    $x = Lancamento::query()->where('descricao', 'like', 'Loja X%')->orderBy('parcela')->get();
    expect($x)->toHaveCount(2)
        ->and($x->pluck('parcela')->all())->toBe([2, 3])
        ->and($x->pluck('parcelas')->unique()->all())->toBe([3])
        ->and($x->pluck('parcelamento')->unique())->toHaveCount(1)
        ->and(Lancamento::query()->where('descricao', 'Loja Y 1/2')->value('parcelamento'))->not->toBe($x->first()->parcelamento);
});

it('junta a parcela futura de descrição cortada com as que já caíram (correção 18)', function () {
    // Como a Pluggy manda: a mesma purchaseDate; a parcela futura (PENDING) vem cortada em 17 caracteres.
    $compra = ['purchaseDate' => '2026-09-11T22:58:09.000Z', 'totalInstallments' => 15];
    transacoesPorConta([$this->cartao->pluggy_account_id => [
        transacaoDaPluggy(['description' => 'MERCADOLIVRE*MERCADOLIVRE', 'amount' => 370.38, 'date' => '2026-11-12T00:00:00.000Z', 'creditCardMetadata' => [...$compra, 'installmentNumber' => 3]]),
        transacaoDaPluggy(['description' => 'MERCADOLIVRE*MERCADOLIVRE', 'amount' => 370.38, 'date' => '2026-12-12T00:00:00.000Z', 'creditCardMetadata' => [...$compra, 'installmentNumber' => 4]]),
        transacaoDaPluggy(['description' => 'MERCADOLIVRE*MERC', 'amount' => 370.38, 'date' => '2027-01-09T00:00:00.000Z', 'creditCardMetadata' => [...$compra, 'installmentNumber' => 5], 'status' => 'PENDING']),
        // Mesma descrição, outra compra (outra data) e outro total: continuam separadas.
        transacaoDaPluggy(['description' => 'MERCADOLIVRE*MERC', 'amount' => 50.0, 'date' => '2027-01-09T00:00:00.000Z', 'creditCardMetadata' => ['purchaseDate' => '2026-10-02T10:00:00.000Z', 'totalInstallments' => 15, 'installmentNumber' => 4], 'status' => 'PENDING']),
        transacaoDaPluggy(['description' => 'MERCADOLIVRE*MERCADOLIVRE', 'amount' => 80.0, 'date' => '2026-12-12T00:00:00.000Z', 'creditCardMetadata' => ['purchaseDate' => '2026-09-11T22:58:09.000Z', 'totalInstallments' => 10, 'installmentNumber' => 4]]),
    ]]);

    importarLancamentos($this->conexao);

    $porValor = Lancamento::query()->get()->groupBy('valor')->map(fn ($parcelas) => $parcelas->pluck('parcelamento')->unique()->values()->all());
    expect($porValor[37038])->toHaveCount(1)
        ->and($porValor[5000])->toHaveCount(1)->and($porValor[5000][0])->not->toBe($porValor[37038][0])
        ->and($porValor[8000])->toHaveCount(1)->and($porValor[8000][0])->not->toBe($porValor[37038][0]);
});

it('a parcela continua na mesma compra quando deixa de ser futura (correção 18)', function () {
    $compra   = ['purchaseDate' => '2026-09-11T22:58:09.000Z', 'totalInstallments' => 15, 'installmentNumber' => 4];
    $id       = (string) Str::uuid();
    $pendente = transacaoDaPluggy(['id' => $id, 'description' => 'MERCADOLIVRE*MERC', 'amount' => 370.38, 'date' => '2026-12-09T00:00:00.000Z', 'creditCardMetadata' => $compra, 'status' => 'PENDING']);
    transacoesPorConta([$this->cartao->pluggy_account_id => [$pendente]]);
    importarLancamentos($this->conexao);
    $antes = Lancamento::query()->sole()->parcelamento;

    transacoesPorConta([$this->cartao->pluggy_account_id => [
        transacaoDaPluggy(['id' => $id, 'description' => 'MERCADOLIVRE*MERCADOLIVRE', 'amount' => 370.38, 'date' => '2026-12-12T00:00:00.000Z', 'creditCardMetadata' => $compra]),
    ]]);
    importarLancamentos($this->conexao);

    // A descrição fica a da primeira importação (pode ter sido editada à mão); a compra é a mesma.
    expect(Lancamento::query()->sole())->parcelamento->toBe($antes)->descricao->toBe('MERCADOLIVRE*MERC')->data->toDateString()->toBe('2026-12-12');
});

it('grava o mês previsto da fatura que o banco manda, sem usá-lo na competência (correção 19)', function () {
    transacoesPorConta([$this->cartao->pluggy_account_id => [
        transacaoDaPluggy(['description' => 'Com previsão', 'date' => '2026-12-10T00:00:00.000Z', 'creditCardMetadata' => ['billForecastDate' => '2027-02']]),
        transacaoDaPluggy(['description' => 'Sem previsão', 'date' => '2026-12-10T00:00:00.000Z']),
    ]]);

    importarLancamentos($this->conexao);

    expect(Lancamento::query()->where('descricao', 'Com previsão')->sole())->competencia->toBe('2027-01')->fatura_prevista->toBe('2027-02')
        ->and(Lancamento::query()->where('descricao', 'Sem previsão')->value('competencia'))->toBe('2027-01');
});

it('pagamento da fatura pela conta liga à fatura do cartão da conexão', function () {
    transacoesPorConta([
        $this->conta->pluggy_account_id  => [transacaoDaPluggy(['amount' => -900.0, 'category' => 'Credit card payment', 'date' => '2026-12-11T00:00:00.000Z'])],
        $this->cartao->pluggy_account_id => [transacaoDaPluggy(['amount' => -900.0, 'type' => 'CREDIT', 'operationType' => 'PAGAMENTO_FATURA', 'date' => '2026-12-11T00:00:00.000Z'])],
    ]);

    importarLancamentos($this->conexao);

    expect(Lancamento::query()->sole())
        ->natureza->toBe(Natureza::PagamentoFatura)
        ->valor->toBe(90000)
        ->cartao_id->toBeNull()
        ->fatura_cartao_id->toBe($this->cartao->id)
        ->fatura_competencia->toBe('2026-12');
});

it('pagamento da fatura de um cartão de outro banco fica sem fatura ligada', function () {
    $this->cartao->update(['conexao_id' => null, 'pluggy_account_id' => null]);
    transacoesPorConta([$this->conta->pluggy_account_id => [transacaoDaPluggy(['amount' => -900.0, 'category' => 'Credit card payment'])]]);

    importarLancamentos($this->conexao);

    expect(Lancamento::query()->sole())
        ->natureza->toBe(Natureza::PagamentoFatura)
        ->fatura_cartao_id->toBeNull()
        ->fatura_competencia->toBeNull();
});

it('apaga o que sumiu da Pluggy na janela e restaura se voltar', function () {
    $transacao = transacaoDaPluggy();
    transacoesPorConta([$this->conta->pluggy_account_id => [$transacao]]);
    importarLancamentos($this->conexao);

    transacoesPorConta([]);
    expect(importarLancamentos($this->conexao)['removidos'])->toBe(1);
    expect(Lancamento::withTrashed()->sole())->trashed()->toBeTrue()->removido_no_banco->toBeTrue();

    transacoesPorConta([$this->conta->pluggy_account_id => [$transacao]]);
    importarLancamentos($this->conexao);
    expect(Lancamento::query()->sole())->removido_no_banco->toBeFalse();
});

it('não apaga o que está fora da janela relida', function () {
    $antigo = Lancamento::factory()->for($this->usuario)->create([
        'banco_id' => $this->nubank->id, 'conexao_id' => $this->conexao->id, 'pluggy_transaction_id' => (string) Str::uuid(), 'data' => '2026-09-01',
    ]);
    $this->conexao->update(['lancamentos_importados_em' => now()]);
    transacoesPorConta([]);

    expect(importarLancamentos($this->conexao)['removidos'])->toBe(0)
        ->and($antigo->fresh()->trashed())->toBeFalse();
});

it('o que você apagou não volta', function () {
    $transacao = transacaoDaPluggy();
    transacoesPorConta([$this->conta->pluggy_account_id => [$transacao]]);
    importarLancamentos($this->conexao);
    Lancamento::query()->sole()->delete();

    expect(importarLancamentos($this->conexao))->toMatchArray(['importados' => 0, 'atualizados' => 0])
        ->and(Lancamento::query()->count())->toBe(0);
});

it('Pluggy fora do ar no meio: nada é apagado', function () {
    $existente = Lancamento::factory()->for($this->usuario)->create([
        'banco_id' => $this->nubank->id, 'conexao_id' => $this->conexao->id, 'pluggy_transaction_id' => (string) Str::uuid(), 'data' => '2026-12-01',
    ]);
    $cartao = $this->cartao->pluggy_account_id;
    pluggyFalsa(['api.pluggy.ai/v2/transactions*' => fn (Request $r) => $r['accountId'] === $cartao ? Http::response([], 500) : transacoesFalsas([])]);

    expect(fn () => importarLancamentos($this->conexao))->toThrow(App\Exceptions\Domain\PluggyIndisponivelException::class);
    expect($existente->fresh()->trashed())->toBeFalse()
        ->and($this->conexao->fresh()->lancamentos_importados_em)->toBeNull();
});

it('desconectar mantém os lançamentos, desligados da Pluggy', function () {
    transacoesPorConta([$this->conta->pluggy_account_id => [transacaoDaPluggy()]]);
    importarLancamentos($this->conexao);

    app(ConexaoService::class)->desligarDados($this->conexao);

    expect(Lancamento::query()->sole())->conexao_id->toBeNull()->pluggy_transaction_id->toBeNull();
});

it('os lançamentos importados entram no painel', function () {
    transacoesPorConta([
        $this->conta->pluggy_account_id => [transacaoDaPluggy(['amount' => -75.5])],
        // Cartão fecha dia 3: a compra do dia 2 é da fatura de dezembro.
        $this->cartao->pluggy_account_id => [transacaoDaPluggy(['amount' => 120.0, 'date' => '2026-12-02T00:00:00.000Z'])],
    ]);
    importarLancamentos($this->conexao);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson('/v1/painel/resumo?mes=2026-12')
        ->assertOk()
        ->assertJsonPath('data.gastos', 19550)
        ->assertJsonPath('data.gastos_cartao', 12000);
});
