<?php

use App\Models\{Banco, Divida, User};
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-15 12:00:00', 'America/Sao_Paulo'));
    $this->usuario = User::factory()->create();
    $this->c6      = Banco::factory()->create(['slug' => 'c6']);
    $this->divida  = Divida::factory()->for($this->usuario)->doBanco($this->c6)->create(['descricao' => 'Empréstimo pessoal']);
});

it('bloqueia sem autenticação', function () {
    $this->deleteJson("/v1/dividas/{$this->divida->id}")->assertUnauthorized();
    $this->assertNotSoftDeleted($this->divida);
});

it('esconde a dívida (soft delete) e responde 204', function () {
    $token = tokenDeUsuario($this->usuario);

    $this->withToken($token)->deleteJson("/v1/dividas/{$this->divida->id}")->assertNoContent();

    $this->assertSoftDeleted($this->divida);
    $this->withToken($token)->getJson('/v1/dividas')->assertJsonPath('data', []);
    $this->withToken($token)->getJson("/v1/dividas/{$this->divida->id}")->assertNotFound();
    $this->withToken($token)->getJson('/v1/painel/quanto-devo')->assertNotFound();
});

it('responde 404 ao apagar de novo', function () {
    $token = tokenDeUsuario($this->usuario);

    $this->withToken($token)->deleteJson("/v1/dividas/{$this->divida->id}")->assertNoContent();
    $this->withToken($token)->deleteJson("/v1/dividas/{$this->divida->id}")
        ->assertNotFound()
        ->assertJsonPath('code', 'DIVIDA_NAO_ENCONTRADA');
});

it('responde 404 para dívida de outro usuário e não apaga', function () {
    $alheia = Divida::factory()->for(User::factory())->doBanco($this->c6)->create();

    $this->withToken(tokenDeUsuario($this->usuario))
        ->deleteJson("/v1/dividas/{$alheia->id}")
        ->assertNotFound();

    $this->assertNotSoftDeleted($alheia);
});
