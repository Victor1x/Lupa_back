<?php

use App\Models\User;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create(['name' => 'Ana Admin', 'username' => 'ana']);
});

it('bloqueia sem autenticação', function () {
    $this->getJson('/v1/usuarios')->assertUnauthorized();
});

it('recusa usuário comum com 403', function () {
    $this->withToken(tokenDeUsuario(User::factory()->create()))->getJson('/v1/usuarios')->assertForbidden();
});

it('lista os ativos por nome, com ativo e desativado_em', function () {
    User::factory()->create(['name' => 'Carlos', 'username' => 'carlos']);
    User::factory()->create(['name' => 'Bruno', 'username' => 'bruno', 'desativado_em' => now()]);

    $this->withToken(tokenDeUsuario($this->admin))
        ->getJson('/v1/usuarios')
        ->assertOk()
        ->assertJsonPath('data.*.username', ['ana', 'carlos'])
        ->assertJsonPath('data.0.ativo', true)
        ->assertJsonPath('data.0.desativado_em', null)
        ->assertJsonPath('meta.total', 2);
});

it('filtra pela situação', function (string $situacao, array $esperados) {
    User::factory()->create(['name' => 'Carlos', 'username' => 'carlos']);
    User::factory()->create(['name' => 'Bruno', 'username' => 'bruno', 'desativado_em' => now()]);

    $this->withToken(tokenDeUsuario($this->admin))
        ->getJson("/v1/usuarios?situacao={$situacao}")
        ->assertOk()
        ->assertJsonPath('data.*.username', $esperados);
})->with([
    'desativados' => ['desativados', ['bruno']],
    'todos'       => ['todos', ['ana', 'bruno', 'carlos']],
]);

it('busca pelo nome ou pelo username', function (string $busca, array $esperados) {
    User::factory()->create(['name' => 'Carlos Lima', 'username' => 'carlos']);
    User::factory()->create(['name' => 'Maria', 'username' => 'mlima']);

    $this->withToken(tokenDeUsuario($this->admin))
        ->getJson("/v1/usuarios?busca={$busca}")
        ->assertOk()
        ->assertJsonPath('data.*.username', $esperados);
})->with([
    'pelo nome'       => ['Carlos', ['carlos']],
    'pelos dois'      => ['lima', ['carlos', 'mlima']],
    '% e _ são texto' => ['%25_', []],
]);

it('pagina', function () {
    User::factory()->count(3)->create();

    $this->withToken(tokenDeUsuario($this->admin))
        ->getJson('/v1/usuarios?per_page=2&page=2')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.total', 4);
});

it('recusa filtros inválidos com 422', function (string $query, string $campo) {
    $this->withToken(tokenDeUsuario($this->admin))
        ->getJson("/v1/usuarios?{$query}")
        ->assertUnprocessable()
        ->assertJsonValidationErrors($campo);
})->with([
    'situação'      => ['situacao=apagados', 'situacao'],
    'busca curta'   => ['busca=a', 'busca'],
    'página grande' => ['per_page=101', 'per_page'],
]);
