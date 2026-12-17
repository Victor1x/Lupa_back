<?php

it('expõe o Retry-After do 429 para o front em outra origem', function () {
    $origem = (string) collect(config('cors.allowed_origins'))->first();
    $tentar = fn () => $this->withHeader('Origin', $origem)->postJson('/v1/auth/login', ['username' => 'ninguem', 'password' => 'errada']);

    foreach (range(1, 5) as $i) {
        $tentar();
    }

    $tentar()
        ->assertTooManyRequests()
        ->assertHeader('Retry-After')
        ->assertHeader('Access-Control-Allow-Origin', $origem)
        ->assertHeader('Access-Control-Expose-Headers', 'Retry-After');
});
