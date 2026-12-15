<?php

use App\Models\User;

it('bloqueia sem autenticação', function () {
    $this->postJson('/v1/auth/logout')->assertUnauthorized();
});

it('apaga só o token usado; os outros continuam', function () {
    $usuario = User::factory()->create();
    $este    = $usuario->createToken('este')->plainTextToken;
    $outro   = $usuario->createToken('celular')->plainTextToken;

    $this->withToken($este)->postJson('/v1/auth/logout')->assertNoContent();

    expect($usuario->tokens()->pluck('name')->all())->toBe(['celular']);

    $this->app['auth']->forgetGuards();
    $this->withToken($este)->getJson('/v1/perfil')->assertUnauthorized();
    $this->app['auth']->forgetGuards();
    $this->withToken($outro)->getJson('/v1/perfil')->assertOk();
});
