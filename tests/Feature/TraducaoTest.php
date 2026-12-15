<?php

use App\Models\User;

beforeEach(function () {
    $this->token = tokenDeUsuario();
});

it('traduz as mensagens de validação dos filtros do painel', function (string $rota, string $campo, string $mensagem) {
    $this->withToken($this->token)
        ->getJson($rota)
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$campo => $mensagem]);
})->with([
    'mês'    => ['/v1/painel/resumo?mes=2026-13', 'mes', 'O campo mês deve estar no formato Y-m.'],
    'filtro' => ['/v1/painel/gastos-mensais?filtro=abc', 'filtro', 'O filtro selecionado é inválido.'],
    'banco'  => ['/v1/painel/saldos?banco=Nu!', 'banco', 'O formato do campo banco é inválido.'],
]);

it('traduz as mensagens do login', function () {
    $this->postJson('/v1/auth/login', [])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'O campo usuário é obrigatório. (e mais 1 erro)')
        ->assertJsonValidationErrors([
            'username' => 'O campo usuário é obrigatório.',
            'password' => 'O campo senha é obrigatório.',
        ]);
});

it('mantém a mensagem própria do cadastro', function () {
    $admin = User::factory()->admin()->create(['username' => 'chefe']);

    $this->withToken(tokenDeUsuario($admin))
        ->postJson('/v1/auth/cadastro', [
            'name'                  => 'Outro',
            'username'              => 'chefe',
            'password'              => senhaValida(),
            'password_confirmation' => senhaValida(),
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['username' => 'Este username já está em uso.']);
});

it('responde 401 em português', function () {
    $this->getJson('/v1/perfil')
        ->assertUnauthorized()
        ->assertExactJson(['message' => 'Não autenticado.']);
});

it('responde 429 em português e mantém os cabeçalhos do limite', function () {
    for ($i = 1; $i <= 5; $i++) {
        $this->postJson('/v1/auth/login', ['username' => 'ninguem', 'password' => 'errada']);
    }

    $this->postJson('/v1/auth/login', ['username' => 'ninguem', 'password' => 'errada'])
        ->assertTooManyRequests()
        ->assertExactJson(['message' => 'Muitas requisições. Tente de novo em instantes.'])
        ->assertHeader('Retry-After')
        ->assertHeader('X-RateLimit-Limit', '5');
});
