<?php

use App\Models\{Banco, Investimento, User};

beforeEach(function () {
    $this->usuario      = User::factory()->create();
    $this->investimento = Investimento::factory()->for($this->usuario)->create(['banco_id' => Banco::factory()->create(['slug' => 'c6'])->id]);
});

it('bloqueia sem autenticação', function () {
    $this->getJson("/v1/investimentos/{$this->investimento->id}")->assertUnauthorized();
});

it('mostra o investimento do usuário', function () {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson("/v1/investimentos/{$this->investimento->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $this->investimento->id)
        ->assertJsonPath('data.banco', 'c6');
});

it('de outro usuário, apagado ou que não existe → 404', function (string $caso) {
    $token = tokenDeUsuario($caso === 'outro' ? User::factory()->create() : $this->usuario);
    $id    = $caso === 'inexistente' ? 999999 : $this->investimento->id;

    if ($caso === 'apagado') {
        $this->investimento->delete();
    }

    $this->withToken($token)
        ->getJson("/v1/investimentos/{$id}")
        ->assertNotFound()
        ->assertJsonPath('code', 'INVESTIMENTO_NAO_ENCONTRADO');
})->with(['outro', 'apagado', 'inexistente']);
