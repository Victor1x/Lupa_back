<?php

use App\Actions\Auth\RealizarLoginAction;
use App\DTOs\Auth\CredenciaisData;
use App\Exceptions\Domain\CredenciaisInvalidasException;
use App\Models\User;

it('cria token com expires_at em 5 horas', function () {
    $this->freezeSecond();
    $usuario = User::factory()->create(['username' => 'victor', 'password' => senhaValida()]);

    $resultado = app(RealizarLoginAction::class)->execute(new CredenciaisData('victor', senhaValida()));

    $token = $usuario->tokens()->firstOrFail();

    expect($resultado->usuario->is($usuario))->toBeTrue()
        ->and($resultado->expiraEm->equalTo(now()->addHours(5)))->toBeTrue()
        ->and($token->expires_at?->equalTo(now()->addHours(5)))->toBeTrue();
});

it('lança exceção para credenciais inválidas', function () {
    User::factory()->create(['username' => 'victor', 'password' => senhaValida()]);

    app(RealizarLoginAction::class)->execute(new CredenciaisData('victor', 'errada'));
})->throws(CredenciaisInvalidasException::class);
