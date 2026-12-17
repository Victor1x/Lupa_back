<?php

use App\Enums\StatusConexao;
use App\Jobs\SincronizarConexaoJob;
use App\Models\{Banco, Conexao};
use Illuminate\Http\Client\Request;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Facades\{Cache, Http};

beforeEach(function () {
    Cache::flush();
    $this->conexao = Conexao::factory()->create(['status' => StatusConexao::Atualizando]);
});

function rodarJob(Conexao $conexao, bool $pedir = false): void
{
    app()->call([new SincronizarConexaoJob($conexao->id, $pedir), 'handle']);
}

it('atualiza status, erro, banco e datas a partir do item da Pluggy', function () {
    Banco::factory()->create(['slug' => 'nubank', 'nome' => 'Nubank']);
    pluggyFalsa(['api.pluggy.ai/items/*' => Http::response(itemDaPluggy($this->conexao->pluggy_item_id, $this->conexao->user_id, [
        'connector'       => ['id' => 212, 'name' => 'Nubank'],
        'status'          => 'LOGIN_ERROR',
        'executionStatus' => 'INVALID_CREDENTIALS',
        'error'           => ['message' => 'Senha inválida'],
    ]))]);

    rodarJob($this->conexao);

    expect($this->conexao->fresh())
        ->status->toBe(StatusConexao::ErroDeLogin)
        ->status_execucao->toBe('INVALID_CREDENTIALS')
        ->erro->toBe('Senha inválida')
        ->conector_id->toBe(212)
        ->banco->slug->toBe('nubank')
        ->sincronizado_em->toIso8601String()->toBe('2026-12-15T12:00:00+00:00');

    Http::assertNotSent(fn (Request $r) => $r->method() === 'PATCH');
});

it('com pedirSincronizacao, pede à Pluggy antes de ler o item', function () {
    pluggyFalsa([
        'api.pluggy.ai/items/*'      => Http::response(itemDaPluggy($this->conexao->pluggy_item_id, $this->conexao->user_id)),
        'api.pluggy.ai/accounts*'    => Http::response(['results' => [], 'page' => 1, 'totalPages' => 1]),
        'api.pluggy.ai/loans*'       => Http::response(['results' => [], 'page' => 1, 'totalPages' => 1]),
        'api.pluggy.ai/investments*' => Http::response(['results' => [], 'page' => 1, 'totalPages' => 1]),
    ]);

    rodarJob($this->conexao, pedir: true);

    Http::assertSent(fn (Request $r) => $r->method() === 'PATCH');
    expect($this->conexao->fresh()->status)->toBe(StatusConexao::Atualizada);
});

it('rotina das 03:00 com MeuPluggy: não pede sincronização, só lê e importa', function () {
    $this->conexao->update(['conector_id' => 200]);
    pluggyFalsa([
        'api.pluggy.ai/items/*'      => Http::response(itemDaPluggy($this->conexao->pluggy_item_id, $this->conexao->user_id, ['connector' => ['id' => 200, 'name' => 'MeuPluggy']])),
        'api.pluggy.ai/accounts*'    => Http::response(['results' => [], 'page' => 1, 'totalPages' => 1]),
        'api.pluggy.ai/loans*'       => Http::response(['results' => [], 'page' => 1, 'totalPages' => 1]),
        'api.pluggy.ai/investments*' => Http::response(['results' => [], 'page' => 1, 'totalPages' => 1]),
    ]);

    rodarJob($this->conexao, pedir: true);

    Http::assertNotSent(fn (Request $r) => $r->method() === 'PATCH');
    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'accounts'));
    expect($this->conexao->fresh()->status)->toBe(StatusConexao::Atualizada);
});

it('com pedirSincronizacao, item já atualizando ou que não aceita sincronizar não derruba o job', function (string $codigo) {
    pluggyFalsa([
        'api.pluggy.ai/items/*' => fn (Request $r) => $r->method() === 'PATCH'
            ? Http::response(['codeDescription' => $codigo], $codigo === 'ITEM_IS_ALREADY_UPDATING' ? 409 : 400)
            : Http::response(itemDaPluggy($this->conexao->pluggy_item_id, $this->conexao->user_id, ['status' => 'UPDATING'])),
    ]);

    rodarJob($this->conexao, pedir: true);

    expect($this->conexao->fresh()->status)->toBe(StatusConexao::Atualizando);
})->with(['ITEM_IS_ALREADY_UPDATING', 'MEU_PLUGGY_ITEM_UPDATE_NOT_ALLOWED']);

it('status desconhecido da Pluggy vira Desatualizada', function () {
    pluggyFalsa(['api.pluggy.ai/items/*' => Http::response(itemDaPluggy($this->conexao->pluggy_item_id, $this->conexao->user_id, ['status' => 'NOVO_STATUS']))]);

    rodarJob($this->conexao);

    expect($this->conexao->fresh()->status)->toBe(StatusConexao::Desatualizada);
});

it('item removido na Pluggy: a conexão é desconectada (soft delete)', function () {
    pluggyFalsa(['api.pluggy.ai/items/*' => Http::response([], 404)]);

    rodarJob($this->conexao);

    expect(Conexao::query()->count())->toBe(0)
        ->and(Conexao::withTrashed()->sole()->erro)->toBe('A conexão foi removida na Pluggy.');
});

it('só limita a fila quando pede sincronização à Pluggy', function () {
    expect((new SincronizarConexaoJob(1, true))->middleware())->toHaveCount(1)
        ->and((new SincronizarConexaoJob(1, true))->middleware()[0])->toBeInstanceOf(RateLimited::class)
        ->and((new SincronizarConexaoJob(1))->middleware())->toBe([]);
});
