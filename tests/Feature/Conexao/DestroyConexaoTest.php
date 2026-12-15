<?php

use App\Models\{Conexao, Conta, User};
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\{Cache, Http};

beforeEach(function () {
    Cache::flush();
    $this->usuario = User::factory()->create();
    $this->conexao = Conexao::factory()->for($this->usuario)->create();
});

it('bloqueia sem autenticação', function () {
    $this->deleteJson("/v1/conexoes/{$this->conexao->id}")->assertUnauthorized();
});

it('apaga o item na Pluggy, some da lista e os dados do Lupa ficam', function () {
    pluggyFalsa(['api.pluggy.ai/items/*' => Http::response([], 204)]);
    Conta::factory()->for($this->usuario)->create();

    $this->withToken(tokenDeUsuario($this->usuario))
        ->deleteJson("/v1/conexoes/{$this->conexao->id}")
        ->assertNoContent();

    Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), "/items/{$this->conexao->pluggy_item_id}"));
    expect(Conexao::query()->count())->toBe(0)
        ->and(Conexao::withTrashed()->count())->toBe(1)
        ->and($this->usuario->contas()->count())->toBe(1);

    $this->withToken(tokenDeUsuario($this->usuario))->getJson('/v1/conexoes')->assertExactJson(['data' => []]);
});

it('Pluggy fora do ar → 503 e a conexão continua', function () {
    pluggyFalsa(['api.pluggy.ai/items/*' => Http::response([], 500)]);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->deleteJson("/v1/conexoes/{$this->conexao->id}")
        ->assertStatus(503);

    expect(Conexao::query()->count())->toBe(1);
});

it('conexão de outro usuário → 404, sem chamar a Pluggy', function () {
    pluggyFalsa();
    $this->withToken(tokenDeUsuario(User::factory()->create()))
        ->deleteJson("/v1/conexoes/{$this->conexao->id}")
        ->assertNotFound();

    Http::assertNothingSent();
});
