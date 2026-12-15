<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    $this->usuario = User::factory()->create(['username' => 'maria', 'password' => senhaValida()]);
    $this->nova    = 'Outra-Senha-Forte-De-Teste-2026!Xyz';
});

it('bloqueia sem autenticação', function () {
    $this->patchJson('/v1/perfil/senha', [])->assertUnauthorized();
});

it('troca a senha: a nova entra e a antiga não', function () {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->patchJson('/v1/perfil/senha', ['senha_atual' => senhaValida(), 'password' => $this->nova, 'password_confirmation' => $this->nova])
        ->assertNoContent();

    expect(Hash::check($this->nova, (string) $this->usuario->fresh()?->password))->toBeTrue();

    $this->app['auth']->forgetGuards();
    $this->postJson('/v1/auth/login', ['username' => 'maria', 'password' => senhaValida()])->assertUnauthorized();
    $this->postJson('/v1/auth/login', ['username' => 'maria', 'password' => $this->nova])->assertOk();
});

it('apaga os outros tokens e mantém o atual', function () {
    $atual = $this->usuario->createToken('este')->plainTextToken;
    $outro = $this->usuario->createToken('celular')->plainTextToken;

    $this->withToken($atual)
        ->patchJson('/v1/perfil/senha', ['senha_atual' => senhaValida(), 'password' => $this->nova, 'password_confirmation' => $this->nova])
        ->assertNoContent();

    expect($this->usuario->tokens()->pluck('name')->all())->toBe(['este']);

    $this->app['auth']->forgetGuards();
    $this->withToken($outro)->getJson('/v1/perfil')->assertUnauthorized();
    $this->app['auth']->forgetGuards();
    $this->withToken($atual)->getJson('/v1/perfil')->assertOk();
});

it('recusa com 422 em português', function (array $corpo, string $campo, ?string $mensagem) {
    $resposta = $this->withToken(tokenDeUsuario($this->usuario))
        ->patchJson('/v1/perfil/senha', $corpo)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($campo);

    if ($mensagem !== null) {
        $resposta->assertJsonPath("errors.{$campo}.0", $mensagem);
    }

    expect(Hash::check(senhaValida(), (string) $this->usuario->fresh()?->password))->toBeTrue();
})->with([
    'sem senha atual'       => fn () => [['password' => $this->nova, 'password_confirmation' => $this->nova], 'senha_atual', 'O campo senha atual é obrigatório.'],
    'senha atual errada'    => fn () => [['senha_atual' => 'errada', 'password' => $this->nova, 'password_confirmation' => $this->nova], 'senha_atual', 'A senha atual está incorreta.'],
    'nova igual à atual'    => fn () => [['senha_atual' => senhaValida(), 'password' => senhaValida(), 'password_confirmation' => senhaValida()], 'password', 'A nova senha precisa ser diferente da atual.'],
    'confirmação diferente' => fn () => [['senha_atual' => senhaValida(), 'password' => $this->nova, 'password_confirmation' => 'outra'], 'password', null],
    'senha fraca'           => fn () => [['senha_atual' => senhaValida(), 'password' => 'curta', 'password_confirmation' => 'curta'], 'password', null],
]);

it('limita a 5 tentativas por minuto', function () {
    $token = tokenDeUsuario($this->usuario);

    foreach (range(1, 5) as $_) {
        $this->withToken($token)->patchJson('/v1/perfil/senha', ['senha_atual' => 'errada'])->assertUnprocessable();
    }

    $this->withToken($token)->patchJson('/v1/perfil/senha', ['senha_atual' => 'errada'])->assertTooManyRequests();
});
