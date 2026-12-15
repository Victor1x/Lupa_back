<?php

use App\Models\User;

beforeEach(function () {
    $this->usuario = User::factory()->create([
        'username' => 'victor',
        'password' => senhaValida(),
    ]);
});

it('faz login e devolve o token', function () {
    $this->postJson('/v1/auth/login', ['username' => 'victor', 'password' => senhaValida()])
        ->assertOk()
        ->assertJsonStructure(['data' => ['token', 'tipo', 'expira_em', 'usuario' => ['id', 'name', 'username', 'papel']]])
        ->assertJsonPath('data.tipo', 'Bearer')
        ->assertJsonPath('data.usuario.username', 'victor')
        ->assertJsonMissingPath('data.usuario.password');
});

it('acha o usuário com espaços e maiúsculas no username', function () {
    $this->postJson('/v1/auth/login', ['username' => '  VICTOR ', 'password' => senhaValida()])
        ->assertOk();
});

it('recusa senha errada com 401', function () {
    $this->postJson('/v1/auth/login', ['username' => 'victor', 'password' => 'errada'])
        ->assertUnauthorized()
        ->assertJsonPath('code', 'CREDENCIAIS_INVALIDAS')
        ->assertJsonPath('message', 'Usuário ou senha inválidos.');
});

it('responde igual para username inexistente e senha errada', function () {
    $senhaErrada = $this->postJson('/v1/auth/login', ['username' => 'victor', 'password' => 'errada']);
    $inexistente = $this->postJson('/v1/auth/login', ['username' => 'ninguem', 'password' => 'errada']);

    expect($inexistente->status())->toBe($senhaErrada->status())
        ->and($inexistente->json())->toBe($senhaErrada->json());
});

it('valida os campos obrigatórios', function () {
    $this->postJson('/v1/auth/login', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['username', 'password']);
});

it('recusa username e senha gigantes', function () {
    $this->postJson('/v1/auth/login', ['username' => str_repeat('a', 101), 'password' => str_repeat('a', 101)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['username', 'password']);
});

it('limita a 5 tentativas por minuto', function () {
    foreach (range(1, 5) as $tentativa) {
        $this->postJson('/v1/auth/login', ['username' => 'victor', 'password' => 'errada'])->assertUnauthorized();
    }

    $this->postJson('/v1/auth/login', ['username' => 'victor', 'password' => 'errada'])
        ->assertTooManyRequests();
});

it('recusa usuário desativado com o mesmo 401 da senha errada', function () {
    $this->usuario->update(['desativado_em' => now()]);

    $desativado = $this->postJson('/v1/auth/login', ['username' => 'victor', 'password' => senhaValida()]);
    $errada     = $this->postJson('/v1/auth/login', ['username' => 'victor', 'password' => 'errada']);

    $desativado->assertUnauthorized()->assertJsonPath('code', 'CREDENCIAIS_INVALIDAS');
    expect($desativado->json())->toBe($errada->json());
});
