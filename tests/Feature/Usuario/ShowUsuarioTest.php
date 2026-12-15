<?php

use App\Models\User;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
});

it('bloqueia sem autenticação', function () {
    $this->getJson("/v1/usuarios/{$this->admin->id}")->assertUnauthorized();
});

it('mostra o usuário com ativo e desativado_em', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-15 13:00:00', 'UTC'));
    $usuario = User::factory()->create(['name' => 'Maria', 'username' => 'maria', 'desativado_em' => now()]);

    $this->withToken(tokenDeUsuario($this->admin))
        ->getJson("/v1/usuarios/{$usuario->id}")
        ->assertOk()
        ->assertExactJson(['data' => [
            'id'            => $usuario->id,
            'name'          => 'Maria',
            'username'      => 'maria',
            'papel'         => 'usuario',
            'ativo'         => false,
            'desativado_em' => '2026-12-15T13:00:00+00:00',
            'criado_em'     => '2026-12-15T13:00:00+00:00',
        ]]);
});

it('responde 404 para usuário que não existe', function () {
    $this->withToken(tokenDeUsuario($this->admin))
        ->getJson('/v1/usuarios/999999')
        ->assertNotFound()
        ->assertJsonPath('code', 'USUARIO_NAO_ENCONTRADO');
});

it('recusa usuário comum com 403, mesmo para id que não existe', function (bool $existe) {
    $id = $existe ? $this->admin->id : 999999;

    $this->withToken(tokenDeUsuario(User::factory()->create()))
        ->getJson("/v1/usuarios/{$id}")
        ->assertForbidden();
})->with(['existe' => true, 'não existe' => false]);
