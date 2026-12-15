<?php

use App\Jobs\SincronizarConexaoJob;
use App\Models\Conexao;
use Illuminate\Support\Facades\{Cache, Queue};

beforeEach(function () {
    Cache::flush();
    Queue::fake();
    pluggyFalsa();
    $this->conexao = Conexao::factory()->create();
});

function webhook(array $corpo, ?string $segredo = 'segredo-do-webhook-de-teste'): Illuminate\Testing\TestResponse
{
    return test()->postJson('/v1/pluggy/webhook', $corpo, $segredo === null ? [] : ['X-Webhook-Secret' => $segredo]);
}

it('sem o segredo ou com o segredo errado → 401, sem fila', function (?string $segredo) {
    webhook(['event' => 'item/updated', 'eventId' => 'e1', 'itemId' => $this->conexao->pluggy_item_id], $segredo)
        ->assertUnauthorized();

    Queue::assertNothingPushed();
})->with(['sem' => null, 'errado' => 'outro']);

it('sem segredo configurado no .env recusa tudo', function () {
    config(['services.pluggy.webhook_secret' => null]);

    webhook(['event' => 'item/updated', 'eventId' => 'e1', 'itemId' => $this->conexao->pluggy_item_id])->assertUnauthorized();
});

it('com o segredo: 202 e um job para a conexão (só atualizar, sem pedir sincronização)', function () {
    webhook(['event' => 'item/updated', 'eventId' => 'e1', 'itemId' => strtoupper($this->conexao->pluggy_item_id)])
        ->assertStatus(202);

    Queue::assertPushed(SincronizarConexaoJob::class, fn ($job) => $job->conexaoId === $this->conexao->id && !$job->pedirSincronizacao);
});

it('o mesmo eventId duas vezes gera um job só', function () {
    $corpo = ['event' => 'item/updated', 'eventId' => 'repetido', 'itemId' => $this->conexao->pluggy_item_id];

    webhook($corpo)->assertStatus(202);
    webhook($corpo)->assertStatus(202);

    Queue::assertPushed(SincronizarConexaoJob::class, 1);
});

it('item desconhecido ou corpo sem itemId: 202 sem job', function (array $corpo) {
    webhook($corpo)->assertStatus(202);

    Queue::assertNothingPushed();
})->with([
    'desconhecido' => [['event' => 'item/updated', 'eventId' => 'e2', 'itemId' => 'f0000000-0000-4000-8000-000000000000']],
    'sem itemId'   => [['event' => 'connector/status_updated', 'eventId' => 'e3']],
]);

it('não precisa de token do Sanctum', function () {
    webhook(['event' => 'item/updated', 'eventId' => 'e4', 'itemId' => $this->conexao->pluggy_item_id])->assertStatus(202);
});
