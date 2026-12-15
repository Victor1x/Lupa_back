<?php

use App\Models\{Conexao, User};
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\{Cache, Http};

beforeEach(function () {
    Cache::flush();
    $this->usuario = User::factory()->create();
});

function tokenFalso(): void
{
    pluggyFalsa(['api.pluggy.ai/connect_token' => Http::response(['accessToken' => 'token-do-widget'])]);
}

it('bloqueia sem autenticação', function () {
    $this->postJson('/v1/conexoes/token')->assertUnauthorized();
});

it('devolve o connect token e a validade de 30 minutos', function () {
    tokenFalso();
    $this->freezeSecond();

    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson('/v1/conexoes/token')
        ->assertOk()
        ->assertExactJson(['data' => [
            'token'     => 'token-do-widget',
            'expira_em' => now()->addMinutes(30)->setTimezone('America/Sao_Paulo')->toIso8601String(),
        ]]);

    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/connect_token')
        && $r['options']['clientUserId'] === (string) $this->usuario->id && !isset($r['itemId']));
});

it('para reconectar manda o itemId da conexão', function () {
    tokenFalso();
    $conexao = Conexao::factory()->for($this->usuario)->create();

    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson('/v1/conexoes/token', ['conexao' => $conexao->id])
        ->assertOk();

    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/connect_token') && $r['itemId'] === $conexao->pluggy_item_id);
});

it('conexão de outro usuário para reconectar → 404', function () {
    tokenFalso();
    $outra = Conexao::factory()->create();

    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson('/v1/conexoes/token', ['conexao' => $outra->id])
        ->assertNotFound()
        ->assertJsonPath('code', 'CONEXAO_NAO_ENCONTRADA');
});

it('Pluggy fora do ar → 503 sem detalhes da Pluggy', function () {
    pluggyFalsa(['api.pluggy.ai/connect_token' => Http::response(['message' => 'detalhe interno'], 500)]);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson('/v1/conexoes/token')
        ->assertStatus(503)
        ->assertExactJson(['message' => 'Não foi possível falar com a Pluggy. Tente de novo em instantes.', 'code' => 'PLUGGY_INDISPONIVEL']);
});
