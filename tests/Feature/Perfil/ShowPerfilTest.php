<?php

use App\Models\User;

it('retorna o usuário autenticado sem expor a senha nem o e-mail', function () {
    $user = User::factory()->create();

    $this->withToken($user->createToken('teste')->plainTextToken)
        ->getJson('/v1/perfil')
        ->assertOk()
        ->assertJsonPath('data.id', $user->id)
        ->assertJsonPath('data.username', $user->username)
        ->assertJsonPath('data.papel', 'usuario')
        ->assertJsonMissingPath('data.password')
        ->assertJsonMissingPath('data.email');
});

it('rejeita token inválido', function () {
    $this->withToken('token-que-nao-existe')
        ->getJson('/v1/perfil')
        ->assertUnauthorized();
});

it('bloqueia sem autenticação', function () {
    $this->getJson('/v1/perfil')->assertUnauthorized();
});

it('responde JSON mesmo sem o header Accept', function () {
    $this->get('/v1/perfil')
        ->assertUnauthorized()
        ->assertHeader('Content-Type', 'application/json');
});

it('rota inexistente responde 404 em JSON sem o header Accept', function () {
    $this->get('/v1/xyz')
        ->assertNotFound()
        ->assertHeader('Content-Type', 'application/json');
});

it('o prefixo /api não existe mais', function () {
    $this->getJson('/api/v1/perfil')->assertNotFound();
});

it('a rota antiga /v1/user não existe mais (virou /v1/perfil)', function () {
    $this->withToken(tokenDeUsuario())->getJson('/v1/user')->assertNotFound();
});
