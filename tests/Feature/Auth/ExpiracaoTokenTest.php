<?php

use App\Models\User;

it('o token do login vale 20 minutos', function () {
    $this->freezeSecond();
    User::factory()->create(['username' => 'victor', 'password' => senhaValida()]);

    $resposta = $this->postJson('/v1/auth/login', ['username' => 'victor', 'password' => senhaValida()])
        ->assertOk();

    expect($resposta->json('data.expira_em'))->toBe(now()->addMinutes(20)->toIso8601String());

    $token = $resposta->json('data.token');

    $this->travel(19)->minutes();
    $this->withToken($token)->getJson('/v1/perfil')->assertOk();

    $this->app['auth']->forgetGuards();

    $this->travel(2)->minutes();
    $this->withToken($token)->getJson('/v1/perfil')->assertUnauthorized();
});
