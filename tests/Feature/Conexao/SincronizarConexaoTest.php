<?php

use App\Enums\StatusConexao;
use App\Jobs\SincronizarConexaoJob;
use App\Models\{Conexao, User};
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\{Cache, Http, Log, Queue};

beforeEach(function () {
    Cache::flush();
    Queue::fake();
    $this->usuario = User::factory()->create();
    $this->conexao = Conexao::factory()->for($this->usuario)->create();
    // O Http::fake guarda a primeira resposta que casa: cada teste muda o estado, não o fake.
    $this->itemNaPluggy  = [];
    $this->patchNaPluggy = null;
    pluggyFalsa(['api.pluggy.ai/items/*' => fn (Request $r) => $r->method() === 'PATCH'
        ? Http::response($this->patchNaPluggy ?? ['id' => $this->conexao->pluggy_item_id], $this->patchNaPluggy === null ? 200 : 400)
        : Http::response(itemDaPluggy($this->conexao->pluggy_item_id, $this->conexao->user_id, $this->itemNaPluggy))]);
});

it('bloqueia sem autenticação', function () {
    $this->postJson("/v1/conexoes/{$this->conexao->id}/sincronizar")->assertUnauthorized();
});

it('pede a sincronização à Pluggy e responde 202', function () {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson("/v1/conexoes/{$this->conexao->id}/sincronizar")
        ->assertStatus(202)
        ->assertJsonPath('data.status', 'UPDATING');

    Http::assertSent(fn (Request $r) => $r->method() === 'PATCH' && str_ends_with($r->url(), "/items/{$this->conexao->pluggy_item_id}"));
    Queue::assertPushed(SincronizarConexaoJob::class, fn ($job) => $job->conexaoId === $this->conexao->id
        && $job->conferencia === 1 && $job->delay !== null);
});

/** O que a Pluggy simulada responde: o GET do item com `$item`; o PATCH com `$patch` (400) ou 200. */
function pluggyDaSincronizacao(Conexao $conexao, array $item = [], ?array $patch = null): void
{
    test()->itemNaPluggy  = $item;
    test()->patchNaPluggy = $patch;
}

it('manda à Pluggy um objeto JSON vazio, e não uma lista', function () {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson("/v1/conexoes/{$this->conexao->id}/sincronizar")
        ->assertStatus(202);

    Http::assertSent(fn (Request $r) => $r->method() === 'PATCH' && $r->body() === '{}');
});

it('status guardado pede reconexão e a Pluggy ainda pede → 409, sem pedir sincronização', function (StatusConexao $status, string $naPluggy) {
    $this->conexao->update(['status' => $status]);
    pluggyDaSincronizacao($this->conexao, ['status' => $naPluggy]);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson("/v1/conexoes/{$this->conexao->id}/sincronizar")
        ->assertStatus(409)
        ->assertJsonPath('code', 'CONEXAO_PRECISA_RECONECTAR');

    Http::assertNotSent(fn (Request $r) => $r->method() === 'PATCH');
})->with([
    'erro de login'   => [StatusConexao::ErroDeLogin, 'LOGIN_ERROR'],
    'aguardando você' => [StatusConexao::AguardandoUsuario, 'WAITING_USER_INPUT'],
]);

it('reconectada na Pluggy: atualiza o status guardado e sincroniza', function () {
    $this->conexao->update(['status' => StatusConexao::ErroDeLogin, 'erro' => 'Senha inválida']);
    pluggyDaSincronizacao($this->conexao, ['status' => 'UPDATED']);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson("/v1/conexoes/{$this->conexao->id}/sincronizar")
        ->assertStatus(202)
        ->assertJsonPath('data.status', 'UPDATING');

    Http::assertSent(fn (Request $r) => $r->method() === 'PATCH');
    expect($this->conexao->fresh()->erro)->toBeNull();
});

it('MeuPluggy: não pede sincronização, só lê e importa', function () {
    $this->conexao->update(['conector_id' => 200, 'status' => StatusConexao::Atualizada]);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson("/v1/conexoes/{$this->conexao->id}/sincronizar")
        ->assertStatus(202)
        ->assertJsonPath('data.status', 'UPDATED')
        ->assertJsonPath('data.atualiza_sozinha', true);

    Http::assertNotSent(fn (Request $r) => $r->method() === 'PATCH');
    Queue::assertPushed(SincronizarConexaoJob::class, fn ($job) => $job->conexaoId === $this->conexao->id
        && !$job->pedirSincronizacao && $job->conferencia === 0 && $job->delay === null);
});

it('a Pluggy diz que o item não aceita sincronização manual: só lê e importa', function () {
    pluggyDaSincronizacao($this->conexao, patch: ['codeDescription' => 'MEU_PLUGGY_ITEM_UPDATE_NOT_ALLOWED', 'message' => 'MeuPluggy item cant be updated']);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson("/v1/conexoes/{$this->conexao->id}/sincronizar")
        ->assertStatus(202);

    Queue::assertPushed(SincronizarConexaoJob::class, fn ($job) => $job->conferencia === 0 && $job->delay === null);
});

it('item que já está atualizando não é erro', function () {
    pluggyDaSincronizacao($this->conexao, patch: ['codeDescription' => 'ITEM_IS_ALREADY_UPDATING', 'message' => 'Item is already updating']);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson("/v1/conexoes/{$this->conexao->id}/sincronizar")
        ->assertStatus(202)
        ->assertJsonPath('data.status', 'UPDATING');

    Queue::assertPushed(SincronizarConexaoJob::class, fn ($job) => $job->conferencia === 1);
});

it('outro erro da Pluggy → 503, com o código da Pluggy no log', function () {
    Log::spy();
    pluggyDaSincronizacao($this->conexao, patch: ['codeDescription' => 'CONNECTOR_OFFLINE', 'message' => 'connector offline']);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson("/v1/conexoes/{$this->conexao->id}/sincronizar")
        ->assertStatus(503)
        ->assertJsonPath('code', 'PLUGGY_INDISPONIVEL');

    Log::shouldHaveReceived('warning')->withArgs(fn (string $mensagem, array $contexto) => $contexto['codigo'] === 'CONNECTOR_OFFLINE'
        && $contexto['metodo'] === 'PATCH' && !str_contains((string) json_encode($contexto), 'api-key-de-teste'));
    Queue::assertNothingPushed();
});

it('conexão de outro usuário → 404', function () {
    $this->withToken(tokenDeUsuario(User::factory()->create()))
        ->postJson("/v1/conexoes/{$this->conexao->id}/sincronizar")
        ->assertNotFound();

    Http::assertNothingSent();
});

it('limita a 5 por minuto por usuário', function () {
    $token = tokenDeUsuario($this->usuario);

    foreach (range(1, 5) as $_) {
        $this->withToken($token)->postJson("/v1/conexoes/{$this->conexao->id}/sincronizar")->assertStatus(202);
    }

    $this->withToken($token)->postJson("/v1/conexoes/{$this->conexao->id}/sincronizar")->assertTooManyRequests();
});
