<?php

use App\Models\User;

it('o token do login vale 5 horas', function () {
    $this->freezeSecond();
    User::factory()->create(['username' => 'victor', 'password' => senhaValida()]);

    $resposta = $this->postJson('/v1/auth/login', ['username' => 'victor', 'password' => senhaValida()])
        ->assertOk();

    expect($resposta->json('data.expira_em'))->toBe(now()->addHours(5)->toIso8601String());

    $token = $resposta->json('data.token');

    $this->travel(5)->hours();
    $this->travel(-1)->minutes();
    $this->withToken($token)->getJson('/v1/perfil')->assertOk();

    $this->app['auth']->forgetGuards();

    $this->travel(2)->minutes();
    $this->withToken($token)->getJson('/v1/perfil')->assertUnauthorized();
});

it('a expiração padrão é de 300 minutos', function () {
    expect(config('sanctum.expiration'))->toBe(300);
});
