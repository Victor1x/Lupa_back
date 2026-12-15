<?php

use App\Jobs\SincronizarConexaoJob;
use App\Models\{Banco, Conexao, User};
use Illuminate\Support\Facades\{Cache, Http, Queue};

beforeEach(function () {
    Cache::flush();
    Queue::fake();
    $this->usuario = User::factory()->create();
    $this->itemId  = '5c1e7d3a-0000-4000-8000-000000000001';
});

it('bloqueia sem autenticação', function () {
    $this->postJson('/v1/conexoes', ['item_id' => $this->itemId])->assertUnauthorized();
});

it('registra a conexão conferindo o item na Pluggy', function () {
    pluggyFalsa(["api.pluggy.ai/items/{$this->itemId}" => Http::response(itemDaPluggy($this->itemId, $this->usuario->id))]);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson('/v1/conexoes', ['item_id' => $this->itemId])
        ->assertCreated()
        ->assertJsonPath('data.pluggy_item_id', $this->itemId)
        ->assertJsonPath('data.conector_nome', 'Pluggy Bank')
        ->assertJsonPath('data.banco', null)
        ->assertJsonPath('data.status', 'UPDATED')
        ->assertJsonPath('data.status_nome', 'Atualizada')
        ->assertJsonPath('data.sincronizado_em', '2026-12-15T09:00:00-03:00')
        ->assertJsonPath('data.proxima_sincronizacao_em', '2026-12-16T09:00:00-03:00');

    expect(Conexao::query()->sole()->user_id)->toBe($this->usuario->id);
    Queue::assertPushed(SincronizarConexaoJob::class, fn ($job) => $job->conexaoId === Conexao::query()->sole()->id
        && $job->conferencia === 1 && !$job->pedirSincronizacao);
});

it('liga ao banco do Lupa quando o nome do conector bate', function (string $conector, ?string $slug) {
    Banco::factory()->create(['slug' => 'nubank', 'nome' => 'Nubank']);
    Banco::factory()->create(['slug' => 'c6', 'nome' => 'C6 Bank']);
    pluggyFalsa(["api.pluggy.ai/items/{$this->itemId}" => Http::response(itemDaPluggy($this->itemId, $this->usuario->id, ['connector' => ['name' => $conector]]))]);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson('/v1/conexoes', ['item_id' => $this->itemId])
        ->assertCreated()
        ->assertJsonPath('data.banco', $slug);
})->with([
    'Nubank'           => ['Nubank', 'nubank'],
    'C6 Bank'          => ['C6 Bank', 'c6'],
    'com acento/caixa' => ['NUBANK PF', 'nubank'],
    'desconhecido'     => ['Pluggy Bank', null],
]);

it('item de outro usuário ou que não existe → 422, sem registrar', function (bool $existe) {
    pluggyFalsa(["api.pluggy.ai/items/{$this->itemId}" => $existe
        ? Http::response(itemDaPluggy($this->itemId, $this->usuario->id + 999))
        : Http::response([], 404)]);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson('/v1/conexoes', ['item_id' => $this->itemId])
        ->assertUnprocessable()
        ->assertJsonPath('errors.item_id.0', 'Conexão não encontrada na Pluggy.');

    expect(Conexao::query()->count())->toBe(0);
})->with(['de outro usuário' => true, 'não existe' => false]);

it('recusa com 422 em português, sem chamar a Pluggy', function (array $corpo, string $mensagem) {
    pluggyFalsa();
    Conexao::factory()->create(['pluggy_item_id' => $this->itemId]);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson('/v1/conexoes', $corpo)
        ->assertUnprocessable()
        ->assertJsonPath('errors.item_id.0', $mensagem);

    Http::assertNothingSent();
})->with([
    'sem item'   => [[], 'O campo conexão é obrigatório.'],
    'não é uuid' => [['item_id' => 'abc'], 'O campo conexão deve ser um UUID válido.'],
    'repetido'   => [['item_id' => '5c1e7d3a-0000-4000-8000-000000000001'], 'Esta conexão já está registrada.'],
]);

it('Pluggy fora do ar → 503', function () {
    pluggyFalsa(["api.pluggy.ai/items/{$this->itemId}" => Http::response([], 500)]);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson('/v1/conexoes', ['item_id' => $this->itemId])
        ->assertStatus(503)
        ->assertJsonPath('code', 'PLUGGY_INDISPONIVEL');
});
