<?php

use App\Actions\Auth\RealizarLoginAction;
use App\DTOs\Auth\CredenciaisData;
use App\Exceptions\Domain\CredenciaisInvalidasException;
use App\Models\User;

it('cria token com expires_at em 20 minutos', function () {
    $this->freezeSecond();
    $usuario = User::factory()->create(['username' => 'victor', 'password' => senhaValida()]);

    $resultado = app(RealizarLoginAction::class)->execute(new CredenciaisData('victor', senhaValida()));

    $token = $usuario->tokens()->firstOrFail();

    expect($resultado->usuario->is($usuario))->toBeTrue()
        ->and($resultado->expiraEm->equalTo(now()->addMinutes(20)))->toBeTrue()
        ->and($token->expires_at?->equalTo(now()->addMinutes(20)))->toBeTrue();
});

it('lança exceção para credenciais inválidas', function () {
    User::factory()->create(['username' => 'victor', 'password' => senhaValida()]);

    app(RealizarLoginAction::class)->execute(new CredenciaisData('victor', 'errada'));
})->throws(CredenciaisInvalidasException::class);
