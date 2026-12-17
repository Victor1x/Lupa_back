<?php

use App\Actions\Pluggy\ImportarInvestimentosDaPluggyAction;
use App\Enums\{SituacaoInvestimento, TipoInvestimento};
use App\Models\{Banco, Conexao, Investimento, User};
use App\Services\ConexaoService;
use Illuminate\Support\Facades\{Cache, Http, Log};
use Illuminate\Support\Str;

beforeEach(function () {
    Cache::flush();
    $this->usuario               = User::factory()->create();
    $this->c6                    = Banco::factory()->create(['slug' => 'c6', 'nome' => 'C6 Bank']);
    $this->conexao               = Conexao::factory()->for($this->usuario)->create(['banco_id' => $this->c6->id, 'conector_nome' => 'C6 Bank']);
    $this->investimentosDaPluggy = [];
});

/**
 * @param  array<string, mixed>  $extra
 * @return array<string, mixed>
 */
function investimentoDaPluggy(array $extra = []): array
{
    return array_replace([
        'id'                   => (string) Str::uuid(),
        'name'                 => 'CDB1194KL0Z - BANCO MAXIMA S/A',
        'type'                 => 'FIXED_INCOME',
        'subtype'              => 'CDB',
        'code'                 => '0001-02',
        'balance'              => 2000.0,
        'amountOriginal'       => 1000.0,
        'amountProfit'         => 1000.0,
        'amountWithdrawal'     => 2000.0,
        'taxes'                => 10.5,
        'taxes2'               => 2.25,
        'rateType'             => 'CDI',
        'rate'                 => 110,
        'fixedAnnualRate'      => null,
        'lastTwelveMonthsRate' => 12.3456,
        'dueDate'              => '2027-07-19T00:00:00.000Z',
        'purchaseDate'         => '2025-07-15T10:00:00.000Z',
        'date'                 => '2026-12-16T18:27:41.802Z',
        'status'               => 'ACTIVE',
        'institution'          => ['name' => 'BANCO MAXIMA S/A', 'number' => '123'],
        'currencyCode'         => 'BRL',
        'itemId'               => (string) Str::uuid(),
    ], $extra);
}

function importarInvestimentos(Conexao $conexao, array $investimentos): array
{
    test()->investimentosDaPluggy = $investimentos;

    if (!isset(test()->pluggyLigada)) {
        test()->pluggyLigada = true;
        pluggyFalsa(['api.pluggy.ai/investments*' => fn () => Http::response(['results' => test()->investimentosDaPluggy, 'page' => 1, 'totalPages' => 1])]);
    }

    return app(ImportarInvestimentosDaPluggyAction::class)->execute($conexao->fresh());
}

it('importa o investimento em centavos, no banco da conexão', function () {
    $dados = investimentoDaPluggy();

    expect(importarInvestimentos($this->conexao, [$dados]))->toBe(['importados' => 1, 'atualizados' => 0, 'ignorados' => 0, 'removidos' => 0]);

    expect(Investimento::query()->sole())
        ->user_id->toBe($this->usuario->id)
        ->banco_id->toBe($this->c6->id)
        ->conexao_id->toBe($this->conexao->id)
        ->pluggy_investment_id->toBe($dados['id'])
        ->tipo->toBe(TipoInvestimento::RendaFixa)
        ->subtipo->toBe('CDB')
        ->saldo->toBe(200000)
        ->valor_aplicado->toBe(100000)
        ->rendimento->toBe(100000)
        ->disponivel_resgate->toBe(200000)
        ->impostos->toBe(1275)
        ->indexador->toBe('CDI')
        ->taxa->toBe(110.0)
        ->rentabilidade_12m->toBe(12.3456)
        ->situacao->toBe(SituacaoInvestimento::Ativo)
        ->instituicao->toBe('BANCO MAXIMA S/A')
        ->and(Investimento::query()->sole()->vencimento->toDateString())->toBe('2027-07-19')
        ->and(Investimento::query()->sole()->cotado_em->toDateString())->toBe('2026-12-16');
});

it('valor que o banco não manda fica vazio, não vira zero', function () {
    importarInvestimentos($this->conexao, [investimentoDaPluggy(['amountOriginal' => null, 'amountProfit' => null, 'taxes' => null, 'taxes2' => null, 'rate' => null])]);

    expect(Investimento::query()->sole())
        ->valor_aplicado->toBeNull()
        ->rendimento->toBeNull()
        ->impostos->toBeNull()
        ->taxa->toBeNull();
});

it('sincronizar de novo atualiza os valores, sem duplicar', function () {
    $dados = investimentoDaPluggy();
    importarInvestimentos($this->conexao, [$dados]);

    expect(importarInvestimentos($this->conexao, [[...$dados, 'balance' => 2500.55]]))->toMatchArray(['importados' => 0, 'atualizados' => 1]);

    expect(Investimento::query()->count())->toBe(1)
        ->and(Investimento::query()->sole()->saldo)->toBe(250055);
});

it('traduz o tipo da Pluggy; tipo desconhecido vira outro', function (string $daPluggy, TipoInvestimento $doLupa) {
    importarInvestimentos($this->conexao, [investimentoDaPluggy(['type' => $daPluggy])]);

    expect(Investimento::query()->sole()->tipo)->toBe($doLupa);
})->with([
    'renda fixa'   => ['FIXED_INCOME', TipoInvestimento::RendaFixa],
    'fundo'        => ['MUTUAL_FUND', TipoInvestimento::Fundo],
    'ação'         => ['EQUITY', TipoInvestimento::Acao],
    'ETF'          => ['ETF', TipoInvestimento::Etf],
    'COE'          => ['COE', TipoInvestimento::Coe],
    'previdência'  => ['SECURITY', TipoInvestimento::Previdencia],
    'outro'        => ['OTHER', TipoInvestimento::Outro],
    'desconhecido' => ['CRYPTO', TipoInvestimento::Outro],
]);

it('resgatado e pendente ganham a situação certa', function (string $status, SituacaoInvestimento $situacao) {
    importarInvestimentos($this->conexao, [investimentoDaPluggy(['status' => $status])]);

    expect(Investimento::query()->sole()->situacao)->toBe($situacao);
})->with([
    'resgatado' => ['TOTAL_WITHDRAWAL', SituacaoInvestimento::Resgatado],
    'pendente'  => ['PENDING', SituacaoInvestimento::Pendente],
]);

it('o que sumiu da Pluggy é apagado, e volta se reaparecer', function () {
    $fica = investimentoDaPluggy();
    $sai  = investimentoDaPluggy();
    importarInvestimentos($this->conexao, [$fica, $sai]);

    expect(importarInvestimentos($this->conexao, [$fica])['removidos'])->toBe(1)
        ->and(Investimento::query()->count())->toBe(1)
        ->and(Investimento::onlyTrashed()->sole()->pluggy_investment_id)->toBe($sai['id']);

    importarInvestimentos($this->conexao, [$fica, $sai]);

    expect(Investimento::query()->count())->toBe(2)
        ->and(Investimento::onlyTrashed()->count())->toBe(0);
});

it('sem id ou sem nome: ignorado e no log, sem parar a importação', function () {
    Log::spy();

    $contagem = importarInvestimentos($this->conexao, [investimentoDaPluggy(['id' => null]), investimentoDaPluggy(['name' => '  ']), investimentoDaPluggy()]);

    expect($contagem)->toMatchArray(['importados' => 1, 'ignorados' => 2])
        ->and(Investimento::query()->count())->toBe(1);
    Log::shouldHaveReceived('info')->with('Pluggy: investimento não importado.', Mockery::any())->twice();
});

it('conexão sem banco usa o banco criado para o conector', function () {
    $conexao = Conexao::factory()->for($this->usuario)->create(['banco_id' => null, 'conector_nome' => 'Banco Novo']);

    importarInvestimentos($conexao, [investimentoDaPluggy()]);

    expect(Investimento::query()->sole()->banco->slug)->toBe('banco-novo');
});

it('a Pluggy responde 404 (conexão sem investimentos): lista vazia, sem erro', function () {
    pluggyFalsa(['api.pluggy.ai/investments*' => Http::response(['message' => 'not found'], 404)]);

    expect(app(ImportarInvestimentosDaPluggyAction::class)->execute($this->conexao->fresh()))->toMatchArray(['importados' => 0]);
});

it('desconectar mantém os investimentos no Lupa, desligados', function () {
    importarInvestimentos($this->conexao, [investimentoDaPluggy()]);

    app(ConexaoService::class)->desligarDados($this->conexao);

    expect(Investimento::query()->sole())->conexao_id->toBeNull()->pluggy_investment_id->toBeNull();
});

it('o job importa os investimentos depois das dívidas', function () {
    $conexao = $this->conexao;
    pluggyFalsa([
        'api.pluggy.ai/items/*'          => Http::response(itemDaPluggy($conexao->pluggy_item_id, $conexao->user_id, ['status' => 'UPDATED', 'connector' => ['name' => 'C6 Bank']])),
        'api.pluggy.ai/accounts*'        => contasFalsas([]),
        'api.pluggy.ai/v2/transactions*' => transacoesFalsas([]),
        'api.pluggy.ai/bills*'           => contasFalsas([]),
        'api.pluggy.ai/loans*'           => contasFalsas([]),
        'api.pluggy.ai/investments*'     => contasFalsas([investimentoDaPluggy()]),
    ]);

    app()->call([new App\Jobs\SincronizarConexaoJob($conexao->id), 'handle']);

    expect(Investimento::query()->count())->toBe(1);
});
