<?php

use App\Actions\Auth\CadastrarUsuarioAction;
use App\DTOs\Auth\CadastroData;
use App\Enums\Papel;
use Illuminate\Support\Facades\Hash;

it('cria o usuário com senha hasheada, username e papel', function () {
    $usuario = app(CadastrarUsuarioAction::class)->execute(
        new CadastroData('Fulano', 'fulano', senhaValida(), Papel::Admin),
    );

    expect($usuario->username)->toBe('fulano')
        ->and($usuario->papel)->toBe(Papel::Admin)
        ->and($usuario->password)->not->toBe(senhaValida())
        ->and(Hash::check(senhaValida(), $usuario->password))->toBeTrue();
});
