<?php

use App\Enums\StatusConexao;
use App\Jobs\SincronizarConexaoJob;
use App\Models\{Banco, Cartao, Conexao, Conta, User};
use Illuminate\Support\Facades\{Cache, Http, Queue};
use Illuminate\Support\Str;

beforeEach(function () {
    Cache::flush();
    Queue::fake();
    $this->usuario = User::factory()->create();
    $this->conexao = Conexao::factory()->for($this->usuario)->create([
        'banco_id' => Banco::factory()->create(['slug' => 'nubank', 'nome' => 'Nubank'])->id,
        'status'   => StatusConexao::Atualizando,
    ]);
});

function rodar(Conexao $conexao, bool $pedir = false, int $conferencia = 0): void
{
    app()->call([new SincronizarConexaoJob($conexao->id, $pedir, $conferencia), 'handle']);
}

function itemComStatus(Conexao $conexao, string $status): array
{
    return itemDaPluggy($conexao->pluggy_item_id, $conexao->user_id, ['status' => $status, 'connector' => ['name' => 'Nubank']]);
}

it('com o item atualizado, importa contas e cartões', function () {
    pluggyFalsa([
        'api.pluggy.ai/items/*'          => Http::response(itemComStatus($this->conexao, 'UPDATED')),
        'api.pluggy.ai/accounts*'        => contasFalsas([contaDaPluggy('CHECKING_ACCOUNT'), contaDaPluggy('CREDIT_CARD')]),
        'api.pluggy.ai/v2/transactions*' => transacoesFalsas([]),
        'api.pluggy.ai/bills*'           => contasFalsas([]),
        'api.pluggy.ai/loans*'           => contasFalsas([]),
        'api.pluggy.ai/investments*'     => contasFalsas([]),
    ]);

    rodar($this->conexao);

    expect(Conta::query()->count())->toBe(1)->and(Cartao::query()->count())->toBe(1);
    Queue::assertNothingPushed();
});

it('com o item ainda sincronizando, não importa e confere de novo em 2 minutos', function () {
    pluggyFalsa(['api.pluggy.ai/items/*' => Http::response(itemComStatus($this->conexao, 'UPDATING'))]);

    rodar($this->conexao, conferencia: 1);

    expect(Conta::query()->count())->toBe(0);
    Http::assertNotSent(fn ($r) => str_contains($r->url(), '/accounts'));
    Queue::assertPushed(SincronizarConexaoJob::class, fn ($job) => $job->conferencia === 2 && !$job->pedirSincronizacao
        && $job->delay instanceof DateTimeInterface && now()->diffInSeconds($job->delay) >= 119);
});

it('a madrugada (pedir sincronização) também confere de novo', function () {
    pluggyFalsa(['api.pluggy.ai/items/*' => Http::response(itemComStatus($this->conexao, 'UPDATING'))]);

    rodar($this->conexao, pedir: true);

    Queue::assertPushed(SincronizarConexaoJob::class, fn ($job) => $job->conferencia === 1);
});

it('o webhook não confere de novo, e para depois de 15 conferências (30 minutos)', function (int $conferencia) {
    pluggyFalsa(['api.pluggy.ai/items/*' => Http::response(itemComStatus($this->conexao, 'UPDATING'))]);

    rodar($this->conexao, conferencia: $conferencia);

    Queue::assertNothingPushed();
})->with(['webhook' => 0, 'última' => SincronizarConexaoJob::MAX_CONFERENCIAS]);

it('erro de login: não importa nem confere de novo', function () {
    pluggyFalsa(['api.pluggy.ai/items/*' => Http::response(itemComStatus($this->conexao, 'LOGIN_ERROR'))]);

    rodar($this->conexao, conferencia: 1);

    Http::assertNotSent(fn ($r) => str_contains($r->url(), '/accounts'));
    Queue::assertNothingPushed();
});

it('item removido na Pluggy: contas e cartões ficam, desligados', function () {
    $conta = Conta::factory()->for($this->usuario)->create(['conexao_id' => $this->conexao->id, 'pluggy_account_id' => (string) Str::uuid()]);
    pluggyFalsa(['api.pluggy.ai/items/*' => Http::response([], 404)]);

    rodar($this->conexao);

    expect($conta->fresh())->pluggy_account_id->toBeNull()->conexao_id->toBeNull();
});

it('desconectar mantém contas e cartões e os desliga (voltam a ser editáveis)', function () {
    $conta  = Conta::factory()->for($this->usuario)->create(['conexao_id' => $this->conexao->id, 'pluggy_account_id' => (string) Str::uuid()]);
    $cartao = Cartao::factory()->for($this->usuario)->create(['conexao_id' => $this->conexao->id, 'pluggy_account_id' => (string) Str::uuid(), 'vencimento_do_banco' => true]);
    pluggyFalsa(['api.pluggy.ai/items/*' => Http::response([], 204)]);

    $this->withToken(tokenDeUsuario($this->usuario))->deleteJson("/v1/conexoes/{$this->conexao->id}")->assertNoContent();

    expect($conta->fresh())->pluggy_account_id->toBeNull()->conexao_id->toBeNull()
        ->and($cartao->fresh())->pluggy_account_id->toBeNull()->vencimento_do_banco->toBeFalse();
});
