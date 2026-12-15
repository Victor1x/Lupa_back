<?php

use App\Models\{Banco, Conta, User};

beforeEach(function () {
    $this->usuario = User::factory()->create();
    $this->token   = tokenDeUsuario($this->usuario);
    Banco::factory()->create();
});

function esgotar(string $token, string $rota): void
{
    for ($i = 1; $i <= 120; $i++) {
        test()->withToken($token)->getJson($rota)->assertOk();
    }
}

it('limita as rotas autenticadas a 120 requisições por minuto', function (string $rota) {
    esgotar($this->token, $rota);

    $this->withToken($this->token)->getJson($rota)->assertTooManyRequests();
})->with(['/v1/bancos', '/v1/perfil']);

it('conta o limite por usuário', function () {
    esgotar($this->token, '/v1/bancos');

    // Nos testes o guard guarda o usuário entre requisições; numa requisição real cada uma autentica de novo.
    $this->app['auth']->forgetGuards();

    $this->withToken(tokenDeUsuario())->getJson('/v1/bancos')->assertOk();
});

it('separa o limite do painel do limite das outras rotas', function () {
    Conta::factory()->for($this->usuario)->create();

    esgotar($this->token, '/v1/bancos');

    $this->withToken($this->token)->getJson('/v1/painel/saldos')->assertOk();
});

it('aplica o limite também no cadastro', function () {
    $admin = User::factory()->admin()->create();
    $token = tokenDeUsuario($admin);

    esgotar($token, '/v1/perfil');

    $this->withToken($token)
        ->postJson('/v1/auth/cadastro', [])
        ->assertTooManyRequests();
});
