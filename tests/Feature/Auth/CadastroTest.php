<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

function dadosCadastro(array $sobrescrever = []): array
{
    return array_merge([
        'name'                  => 'Fulano de Tal',
        'username'              => 'fulano',
        'password'              => senhaValida(),
        'password_confirmation' => senhaValida(),
    ], $sobrescrever);
}

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->token = $this->admin->createToken('teste')->plainTextToken;
});

it('admin cadastra um usuário', function () {
    $this->withToken($this->token)
        ->postJson('/v1/auth/cadastro', dadosCadastro())
        ->assertCreated()
        ->assertJsonPath('data.username', 'fulano')
        ->assertJsonPath('data.papel', 'usuario')
        ->assertJsonMissingPath('data.password')
        ->assertJsonMissingPath('data.email')
        ->assertJsonMissingPath('data.token');

    $novo = User::query()->where('username', 'fulano')->firstOrFail();

    expect(Hash::check(senhaValida(), $novo->password))->toBeTrue()
        ->and($novo->tokens()->count())->toBe(0);
});

it('admin pode criar outro admin', function () {
    $this->withToken($this->token)
        ->postJson('/v1/auth/cadastro', dadosCadastro(['papel' => 'admin']))
        ->assertCreated()
        ->assertJsonPath('data.papel', 'admin');
});

it('ignora o e-mail enviado no corpo', function () {
    $this->withToken($this->token)
        ->postJson('/v1/auth/cadastro', dadosCadastro(['email' => 'fulano@x.com']))
        ->assertCreated();

    expect(User::query()->where('username', 'fulano')->value('email'))->toBeNull();
});

it('grava o username em minúsculo', function () {
    $this->withToken($this->token)
        ->postJson('/v1/auth/cadastro', dadosCadastro(['username' => ' Fulano ']))
        ->assertCreated()
        ->assertJsonPath('data.username', 'fulano');
});

it('usuário comum não pode cadastrar', function () {
    $comum = User::factory()->create();

    $this->withToken($comum->createToken('teste')->plainTextToken)
        ->postJson('/v1/auth/cadastro', dadosCadastro())
        ->assertForbidden();

    expect(User::query()->where('username', 'fulano')->exists())->toBeFalse();
});

it('exige token', function () {
    $this->postJson('/v1/auth/cadastro', dadosCadastro())->assertUnauthorized();
});

it('recusa username duplicado', function (string $username) {
    User::factory()->create(['username' => 'fulano']);

    $this->withToken($this->token)
        ->postJson('/v1/auth/cadastro', dadosCadastro(['username' => $username]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['username' => 'Este username já está em uso.']);
})->with(['fulano', 'Fulano', ' FULANO ']);

it('recusa username fora do formato', function (string $username) {
    $this->withToken($this->token)
        ->postJson('/v1/auth/cadastro', dadosCadastro(['username' => $username]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('username');
})->with([
    'curto'       => 'ab',
    'longo'       => str_repeat('a', 51),
    'com espaço'  => 'ful ano',
    'com acento'  => 'joão',
    'com símbolo' => 'ful@no',
]);

it('valida os campos obrigatórios', function () {
    $this->withToken($this->token)
        ->postJson('/v1/auth/cadastro', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'username', 'password']);
});

it('recusa papel inválido', function () {
    $this->withToken($this->token)
        ->postJson('/v1/auth/cadastro', dadosCadastro(['papel' => 'dono']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('papel');
});

it('recusa confirmação de senha diferente', function () {
    $this->withToken($this->token)
        ->postJson('/v1/auth/cadastro', dadosCadastro(['password_confirmation' => 'Outra-Senha-De-Teste-2026!Abcdefg']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('password');
});

it('o usuário cadastrado consegue fazer login', function () {
    $this->withToken($this->token)->postJson('/v1/auth/cadastro', dadosCadastro())->assertCreated();

    $this->app['auth']->forgetGuards();

    $this->postJson('/v1/auth/login', ['username' => 'fulano', 'password' => senhaValida()])
        ->assertOk();
});
