<?php

use App\Enums\StatusConexao;
use App\Jobs\SincronizarConexaoJob;
use App\Models\{Conexao, User};
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\{Cache, Http, Queue};

beforeEach(function () {
    Cache::flush();
    Queue::fake();
    $this->usuario = User::factory()->create();
    $this->conexao = Conexao::factory()->for($this->usuario)->create();
    pluggyFalsa(['api.pluggy.ai/items/*' => Http::response(['id' => $this->conexao->pluggy_item_id])]);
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

it('conexão que precisa ser refeita → 409, sem chamar a Pluggy', function (StatusConexao $status) {
    $this->conexao->update(['status' => $status]);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson("/v1/conexoes/{$this->conexao->id}/sincronizar")
        ->assertStatus(409)
        ->assertJsonPath('code', 'CONEXAO_PRECISA_RECONECTAR');

    Http::assertNothingSent();
})->with([StatusConexao::ErroDeLogin, StatusConexao::AguardandoUsuario]);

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
