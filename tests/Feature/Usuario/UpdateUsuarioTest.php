<?php

use App\Enums\Papel;
use App\Models\{Conta, User};
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    $this->admin   = User::factory()->admin()->create(['username' => 'ana']);
    $this->usuario = User::factory()->create(['name' => 'Maria', 'username' => 'maria', 'password' => senhaValida()]);
    $this->nova    = 'Outra-Senha-Forte-De-Teste-2026!Xyz';
});

it('bloqueia sem autenticação', function () {
    $this->patchJson("/v1/usuarios/{$this->usuario->id}", ['name' => 'x'])->assertUnauthorized();
});

it('recusa usuário comum com 403, sem mudar nada', function () {
    $this->withToken(tokenDeUsuario(User::factory()->create()))
        ->patchJson("/v1/usuarios/{$this->usuario->id}", ['papel' => 'admin'])
        ->assertForbidden();

    expect($this->usuario->fresh()?->papel)->toBe(Papel::Usuario);
});

it('responde 404 para usuário que não existe', function () {
    $this->withToken(tokenDeUsuario($this->admin))
        ->patchJson('/v1/usuarios/999999', ['name' => 'x'])
        ->assertNotFound()
        ->assertJsonPath('code', 'USUARIO_NAO_ENCONTRADO');
});

it('muda o nome e o papel', function () {
    $this->withToken(tokenDeUsuario($this->admin))
        ->patchJson("/v1/usuarios/{$this->usuario->id}", ['name' => 'Maria Souza', 'papel' => 'admin'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Maria Souza')
        ->assertJsonPath('data.papel', 'admin')
        ->assertJsonPath('data.username', 'maria');
});

it('desativar apaga os tokens, mantém os dados e o login é recusado igual à senha errada', function () {
    $tokenDela = tokenDeUsuario($this->usuario);
    Conta::factory()->for($this->usuario)->create();

    $this->withToken(tokenDeUsuario($this->admin))
        ->patchJson("/v1/usuarios/{$this->usuario->id}", ['ativo' => false])
        ->assertOk()
        ->assertJsonPath('data.ativo', false);

    expect($this->usuario->tokens()->count())->toBe(0)
        ->and($this->usuario->contas()->count())->toBe(1)
        ->and($this->usuario->fresh()?->desativado_em)->not->toBeNull();

    $this->app['auth']->forgetGuards();
    $this->withToken($tokenDela)->getJson('/v1/perfil')->assertUnauthorized();

    $desativado = $this->postJson('/v1/auth/login', ['username' => 'maria', 'password' => senhaValida()]);
    $errada     = $this->postJson('/v1/auth/login', ['username' => 'maria', 'password' => 'errada']);

    $desativado->assertUnauthorized()->assertJsonPath('code', 'CREDENCIAIS_INVALIDAS');
    expect($desativado->json())->toBe($errada->json());
});

it('reativar deixa entrar de novo', function () {
    $this->usuario->update(['desativado_em' => now()]);

    $this->withToken(tokenDeUsuario($this->admin))
        ->patchJson("/v1/usuarios/{$this->usuario->id}", ['ativo' => true])
        ->assertOk()
        ->assertJsonPath('data.ativo', true)
        ->assertJsonPath('data.desativado_em', null);

    $this->postJson('/v1/auth/login', ['username' => 'maria', 'password' => senhaValida()])->assertOk();
});

it('senha nova pelo admin: apaga os tokens e a nova entra', function () {
    tokenDeUsuario($this->usuario);

    $this->withToken(tokenDeUsuario($this->admin))
        ->patchJson("/v1/usuarios/{$this->usuario->id}", ['password' => $this->nova, 'password_confirmation' => $this->nova])
        ->assertOk();

    expect($this->usuario->tokens()->count())->toBe(0)
        ->and(Hash::check($this->nova, (string) $this->usuario->fresh()?->password))->toBeTrue();

    $this->postJson('/v1/auth/login', ['username' => 'maria', 'password' => $this->nova])->assertOk();
});

it('mudar só o nome não apaga os tokens dela', function () {
    tokenDeUsuario($this->usuario);

    $this->withToken(tokenDeUsuario($this->admin))
        ->patchJson("/v1/usuarios/{$this->usuario->id}", ['name' => 'Maria S.'])
        ->assertOk();

    expect($this->usuario->tokens()->count())->toBe(1);
});

it('recusa com 422 em português', function (array $corpo, string $campo, ?string $mensagem) {
    $this->withToken(tokenDeUsuario($this->admin))
        ->patchJson("/v1/usuarios/{$this->usuario->id}", $corpo)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($campo);

    if ($mensagem !== null) {
        expect($this->withToken(tokenDeUsuario($this->admin))->patchJson("/v1/usuarios/{$this->usuario->id}", $corpo)->json("errors.{$campo}.0"))->toBe($mensagem);
    }

    expect($this->usuario->fresh()?->username)->toBe('maria');
})->with([
    'username'            => [['username' => 'outra'], 'username', 'O usuário (login) não muda.'],
    'papel inválido'      => [['papel' => 'dono'], 'papel', null],
    'ativo inválido'      => [['ativo' => 'talvez'], 'ativo', null],
    'nome longo'          => [['name' => str_repeat('a', 151)], 'name', null],
    'senha sem confirmar' => [['password' => 'Outra-Senha-Forte-De-Teste-2026!Xyz'], 'password', null],
    'senha fraca'         => [['password' => 'curta', 'password_confirmation' => 'curta'], 'password', null],
]);

it('o admin não pode se desativar nem tirar o próprio papel de admin', function (array $corpo, string $campo, string $mensagem) {
    $this->withToken(tokenDeUsuario($this->admin))
        ->patchJson("/v1/usuarios/{$this->admin->id}", $corpo)
        ->assertUnprocessable()
        ->assertJsonPath("errors.{$campo}.0", $mensagem);

    expect($this->admin->fresh())
        ->papel->toBe(Papel::Admin)
        ->desativado_em->toBeNull();
})->with([
    'desativar' => [['ativo' => false], 'ativo', 'Você não pode desativar a si mesmo.'],
    'rebaixar'  => [['papel' => 'usuario'], 'papel', 'Você não pode tirar o seu próprio papel de administrador.'],
]);

it('o admin pode mudar o próprio nome', function () {
    $this->withToken(tokenDeUsuario($this->admin))
        ->patchJson("/v1/usuarios/{$this->admin->id}", ['name' => 'Ana', 'papel' => 'admin', 'ativo' => true])
        ->assertOk()
        ->assertJsonPath('data.name', 'Ana');
});

it('pode rebaixar outro admin', function () {
    $outro = User::factory()->admin()->create();

    $this->withToken(tokenDeUsuario($this->admin))
        ->patchJson("/v1/usuarios/{$outro->id}", ['papel' => 'usuario'])
        ->assertOk()
        ->assertJsonPath('data.papel', 'usuario');
});
