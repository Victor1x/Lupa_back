<?php

use App\Models\User;

function cadastrarComSenha(string $senha): Illuminate\Testing\TestResponse
{
    $admin = User::factory()->admin()->create();

    return test()->withToken($admin->createToken('teste')->plainTextToken)
        ->postJson('/v1/auth/cadastro', [
            'name'                  => 'Fulano',
            'username'              => 'fulano',
            'password'              => $senha,
            'password_confirmation' => $senha,
        ]);
}

it('recusa senha fora da regra', function (string $senha) {
    cadastrarComSenha($senha)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('password');
})->with([
    'menos de 32'   => 'Curta-2026!Abc',
    'mais de 50'    => 'Senha-Forte-De-Teste-2026!Abcdef' . str_repeat('x', 19),
    'sem maiúscula' => 'senha-forte-de-teste-2026!abcdef',
    'sem minúscula' => 'SENHA-FORTE-DE-TESTE-2026!ABCDEF',
    'sem número'    => 'Senha-Forte-De-Teste-XXXX!Abcdef',
    'sem símbolo'   => 'SenhaForteDeTeste2026AbcdefGhijk',
]);

it('aceita senha válida', function () {
    cadastrarComSenha(senhaValida())->assertCreated();
});

it('aceita os limites exatos de 32 e 50 caracteres', function (int $tamanho) {
    $senha = str_pad('Aa1!', $tamanho, 'x');

    expect(strlen($senha))->toBe($tamanho);

    cadastrarComSenha($senha)->assertCreated();
})->with([32, 50]);
