<?php

use App\Actions\Pluggy\ImportarContasDaPluggyAction;
use App\Enums\TipoConta;
use App\Models\{Banco, Cartao, Conexao, Conta, Divida, Fatura, Investimento, Lancamento, User};
use App\Services\ConexaoService;
use Illuminate\Support\{Carbon, Str};
use Illuminate\Support\Facades\{Cache, Http};

beforeEach(function () {
    Cache::flush();
    Carbon::setTestNow(Carbon::parse('2026-12-16 12:00:00', 'America/Sao_Paulo'));
    $this->usuario  = User::factory()->create();
    $this->c6       = Banco::factory()->create(['slug' => 'c6', 'nome' => 'C6 Bank']);
    $this->conexao  = Conexao::factory()->for($this->usuario)->create(['conector_id' => 200, 'conector_nome' => 'MeuPluggy', 'banco_id' => null]);
    $this->corrente = contaDaPluggy('CHECKING_ACCOUNT', ['name' => 'C6 BANK']);
    $this->cartao   = contaDaPluggy('CREDIT_CARD', ['name' => 'BANDEIRADO ', 'marketingName' => 'C6 PAR2', 'number' => 'xxxx8670']);
});

function importarMeuPluggy(Conexao $conexao, array $contas): array
{
    test()->contasDaPluggy = $contas;

    if (!isset(test()->pluggyLigada)) {
        test()->pluggyLigada = true;
        pluggyFalsa(['api.pluggy.ai/accounts*' => fn () => contasFalsas(test()->contasDaPluggy)]);
    }

    return app(ImportarContasDaPluggyAction::class)->execute($conexao->fresh());
}

it('acha o banco pelo nome da conta corrente ("C6 BANK" → C6 Bank)', function () {
    importarMeuPluggy($this->conexao, [$this->corrente, $this->cartao]);

    expect($this->conexao->fresh()->banco_id)->toBe($this->c6->id)
        ->and(Conta::query()->sole()->banco_id)->toBe($this->c6->id)
        ->and(Cartao::query()->sole()->banco_id)->toBe($this->c6->id)
        ->and(Banco::query()->where('slug', 'meupluggy')->exists())->toBeFalse();
});

it('sem conta corrente, usa o nome da poupança', function () {
    importarMeuPluggy($this->conexao, [contaDaPluggy('SAVINGS_ACCOUNT', ['name' => 'C6 BANK'])]);

    expect($this->conexao->fresh()->banco_id)->toBe($this->c6->id);
});

it('banco que não está na lista é criado com o nome da conta', function () {
    importarMeuPluggy($this->conexao, [contaDaPluggy('CHECKING_ACCOUNT', ['name' => 'BANCO INTER'])]);

    expect($this->conexao->fresh()->banco)->slug->toBe('banco-inter')->nome->toBe('Banco Inter');
});

it('sem conta com nome (só cartão), cai no banco do conector, como antes', function () {
    importarMeuPluggy($this->conexao, [$this->cartao]);

    expect($this->conexao->fresh()->banco->slug)->toBe('meupluggy');
});

it('move o que já estava no banco "MeuPluggy" e apaga esse banco', function () {
    $meuPluggy = Banco::factory()->create(['slug' => 'meupluggy', 'nome' => 'MeuPluggy']);
    $this->conexao->update(['banco_id' => $meuPluggy->id]);
    $conta  = Conta::factory()->for($this->usuario)->create(['banco_id' => $meuPluggy->id, 'tipo' => TipoConta::Corrente, 'conexao_id' => $this->conexao->id, 'pluggy_account_id' => $this->corrente['id']]);
    $cartao = Cartao::factory()->for($this->usuario)->create(['banco_id' => $meuPluggy->id, 'conexao_id' => $this->conexao->id, 'pluggy_account_id' => $this->cartao['id']]);
    $cartao->finais()->create(['final' => '8670', 'virtual' => false]);
    $compra       = Lancamento::factory()->for($this->usuario)->noCartao($cartao)->create(['conexao_id' => $this->conexao->id, 'pluggy_transaction_id' => (string) Str::uuid()]);
    $fatura       = Fatura::factory()->for($cartao)->create(['competencia' => '2026-12']);
    $pix          = Lancamento::factory()->for($this->usuario)->create(['banco_id' => $meuPluggy->id, 'conexao_id' => $this->conexao->id, 'pluggy_transaction_id' => (string) Str::uuid()]);
    $divida       = Divida::factory()->for($this->usuario)->create(['banco_id' => $meuPluggy->id, 'conexao_id' => $this->conexao->id, 'pluggy_loan_id' => 'contrato-1']);
    $investimento = Investimento::factory()->for($this->usuario)->create(['banco_id' => $meuPluggy->id, 'conexao_id' => $this->conexao->id]);

    importarMeuPluggy($this->conexao, [$this->corrente, $this->cartao]);

    expect($conta->fresh()->banco_id)->toBe($this->c6->id)
        ->and($cartao->fresh()->banco_id)->toBe($this->c6->id)
        ->and($compra->fresh()->banco_id)->toBe($this->c6->id)
        ->and($pix->fresh()->banco_id)->toBe($this->c6->id)
        ->and($fatura->fresh()->cartao_id)->toBe($cartao->id)
        ->and($divida->fresh()->banco_id)->toBe($this->c6->id)
        ->and($investimento->fresh()->banco_id)->toBe($this->c6->id)
        ->and(Conta::query()->count())->toBe(1)
        ->and(Cartao::query()->count())->toBe(1)
        ->and(Banco::query()->whereKey($meuPluggy->id)->exists())->toBeFalse();
});

it('liga a conta e o cartão que você já tinha no banco certo, sem duplicar', function () {
    $meuPluggy = Banco::factory()->create(['slug' => 'meupluggy', 'nome' => 'MeuPluggy']);
    $this->conexao->update(['banco_id' => $meuPluggy->id]);
    $importada       = Conta::factory()->for($this->usuario)->create(['banco_id' => $meuPluggy->id, 'tipo' => TipoConta::Corrente, 'saldo' => 777700, 'conexao_id' => $this->conexao->id, 'pluggy_account_id' => $this->corrente['id']]);
    $contaManual     = Conta::factory()->for($this->usuario)->create(['banco_id' => $this->c6->id, 'tipo' => TipoConta::Corrente, 'saldo' => 100]);
    $cartaoImportado = Cartao::factory()->for($this->usuario)->create(['banco_id' => $meuPluggy->id, 'conexao_id' => $this->conexao->id, 'pluggy_account_id' => $this->cartao['id'], 'limite' => 900000]);
    $finalImportado  = $cartaoImportado->finais()->create(['final' => '8670', 'virtual' => false]);
    $cartaoManual    = Cartao::factory()->for($this->usuario)->create(['banco_id' => $this->c6->id, 'nome' => 'Meu C6']);
    $finalManual     = $cartaoManual->finais()->create(['final' => '8670', 'virtual' => false]);
    $compra          = Lancamento::factory()->for($this->usuario)->noCartao($cartaoImportado)->create(['cartao_final_id' => $finalImportado->id, 'conexao_id' => $this->conexao->id, 'pluggy_transaction_id' => (string) Str::uuid()]);
    $fatura          = Fatura::factory()->for($cartaoImportado)->create(['competencia' => '2026-11']);

    importarMeuPluggy($this->conexao, [$this->corrente, $this->cartao]);

    expect(Conta::withTrashed()->count())->toBe(1)
        ->and($contaManual->fresh())->pluggy_account_id->toBe($this->corrente['id'])->conexao_id->toBe($this->conexao->id)
        ->and(Conta::query()->whereKey($importada->id)->exists())->toBeFalse()
        ->and(Cartao::query()->count())->toBe(1)
        ->and($cartaoManual->fresh())->pluggy_account_id->toBe($this->cartao['id'])->nome->toBe('Meu C6')->limite->toBe(300000)
        ->and($compra->fresh())->cartao_id->toBe($cartaoManual->id)->cartao_final_id->toBe($finalManual->id)->banco_id->toBe($this->c6->id)
        ->and($fatura->fresh()->cartao_id)->toBe($cartaoManual->id);
});

it('o banco achado fica: a sincronização não volta para o banco do conector', function () {
    importarMeuPluggy($this->conexao, [$this->corrente]);

    app(ConexaoService::class)->atualizarDoItem($this->conexao->fresh(), itemDaPluggy($this->conexao->pluggy_item_id, $this->usuario->id, ['connector' => ['id' => 200, 'name' => 'MeuPluggy']]));

    expect($this->conexao->fresh()->banco_id)->toBe($this->c6->id);
});

it('banco escolhido à mão não é trocado pelo das contas', function () {
    $nubank = Banco::factory()->create(['slug' => 'nubank', 'nome' => 'Nubank']);
    $this->conexao->update(['banco_id' => $nubank->id]);

    importarMeuPluggy($this->conexao, [$this->corrente]);

    expect($this->conexao->fresh()->banco_id)->toBe($nubank->id);
});

it('conector que diz o banco não usa o nome das contas', function () {
    $nubank  = Banco::factory()->create(['slug' => 'nubank', 'nome' => 'Nubank']);
    $conexao = Conexao::factory()->for($this->usuario)->create(['conector_nome' => 'Nubank', 'banco_id' => $nubank->id]);

    importarMeuPluggy($conexao, [contaDaPluggy('CHECKING_ACCOUNT', ['name' => 'C6 BANK'])]);

    expect($conexao->fresh()->banco_id)->toBe($nubank->id);
});

it('o banco do conector não é apagado enquanto outra conexão ainda usa', function () {
    $meuPluggy = Banco::factory()->create(['slug' => 'meupluggy', 'nome' => 'MeuPluggy']);
    $this->conexao->update(['banco_id' => $meuPluggy->id]);
    Conexao::factory()->create(['conector_id' => 200, 'conector_nome' => 'MeuPluggy', 'banco_id' => $meuPluggy->id]);

    importarMeuPluggy($this->conexao, [$this->corrente]);

    expect(Banco::query()->whereKey($meuPluggy->id)->exists())->toBeTrue();
});

it('job inteiro: conexão já no banco certo continua nele, sem recriar o banco do conector', function () {
    $this->conexao->update(['banco_id' => $this->c6->id]);
    Conta::factory()->for($this->usuario)->create(['banco_id' => $this->c6->id, 'tipo' => TipoConta::Corrente, 'conexao_id' => $this->conexao->id, 'pluggy_account_id' => $this->corrente['id']]);
    $vazio = Http::response(['results' => [], 'page' => 1, 'totalPages' => 1]);

    pluggyFalsa([
        'api.pluggy.ai/items/*'          => Http::response(itemDaPluggy($this->conexao->pluggy_item_id, $this->usuario->id, ['connector' => ['id' => 200, 'name' => 'MeuPluggy']])),
        'api.pluggy.ai/accounts*'        => contasFalsas([$this->corrente, $this->cartao]),
        'api.pluggy.ai/bills*'           => $vazio,
        'api.pluggy.ai/v2/transactions*' => transacoesFalsas([]),
        'api.pluggy.ai/loans*'           => $vazio,
        'api.pluggy.ai/investments*'     => $vazio,
    ]);

    app()->call([new App\Jobs\SincronizarConexaoJob($this->conexao->id, true), 'handle']);

    expect($this->conexao->fresh()->banco_id)->toBe($this->c6->id)
        ->and(Banco::query()->where('slug', 'meupluggy')->exists())->toBeFalse();
});

it('conexão sem banco com dados no C6 usa o C6, sem criar o banco do conector', function () {
    Conta::factory()->for($this->usuario)->create(['banco_id' => $this->c6->id, 'tipo' => TipoConta::Corrente, 'conexao_id' => $this->conexao->id, 'pluggy_account_id' => $this->corrente['id']]);

    // Só o cartão, sem nome de conta: o banco não sai das contas da Pluggy.
    importarMeuPluggy($this->conexao, [$this->cartao]);

    expect($this->conexao->fresh()->banco_id)->toBe($this->c6->id)
        ->and(Cartao::query()->sole()->banco_id)->toBe($this->c6->id)
        ->and(Banco::query()->where('slug', 'meupluggy')->exists())->toBeFalse();
});

it('outra importação antes das contas também usa o banco dos dados', function () {
    Cartao::factory()->for($this->usuario)->create(['banco_id' => $this->c6->id, 'conexao_id' => $this->conexao->id, 'pluggy_account_id' => $this->cartao['id']]);

    $banco = app(ConexaoService::class)->bancoParaImportar($this->conexao->fresh());

    expect($banco->id)->toBe($this->c6->id)
        ->and($this->conexao->fresh()->banco_id)->toBe($this->c6->id)
        ->and(Banco::query()->where('slug', 'meupluggy')->exists())->toBeFalse();
});

it('conexão no banco do conector vazio, com os dados no C6, volta para o C6 e o banco vazio some', function () {
    $meuPluggy = Banco::factory()->create(['slug' => 'meupluggy', 'nome' => 'MeuPluggy']);
    $this->conexao->update(['banco_id' => $meuPluggy->id]);
    Conta::factory()->for($this->usuario)->create(['banco_id' => $this->c6->id, 'tipo' => TipoConta::Corrente, 'conexao_id' => $this->conexao->id, 'pluggy_account_id' => $this->corrente['id']]);

    importarMeuPluggy($this->conexao, [$this->corrente, $this->cartao]);

    expect($this->conexao->fresh()->banco_id)->toBe($this->c6->id)
        ->and(Conta::query()->sole()->banco_id)->toBe($this->c6->id)
        ->and(Banco::query()->whereKey($meuPluggy->id)->exists())->toBeFalse();
});
