<?php

use App\Models\{Cartao, CartaoFinal, User};

beforeEach(function () {
    $this->usuario = User::factory()->create();
    $this->cartao  = Cartao::factory()->for($this->usuario)->create();
    $this->final   = CartaoFinal::factory()->for($this->cartao)->virtual('Uber')->create(['final' => '5678']);
    $this->url     = "/v1/cartoes/{$this->cartao->id}/finais/{$this->final->id}";
});

it('bloqueia sem autenticação', function () {
    $this->patchJson($this->url, ['apelido' => 'x'])->assertUnauthorized();
});

it('muda o apelido e o virtual', function () {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->patchJson($this->url, ['apelido' => 'Corridas', 'virtual' => false])
        ->assertOk()
        ->assertJsonPath('data.finais.0.apelido', 'Corridas')
        ->assertJsonPath('data.finais.0.virtual', false)
        ->assertJsonPath('data.finais.0.final', '5678');
});

it('muda só o enviado e aceita apagar o apelido', function () {
    $token = tokenDeUsuario($this->usuario);

    $this->withToken($token)->patchJson($this->url, ['virtual' => false])->assertOk()->assertJsonPath('data.finais.0.apelido', 'Uber');
    $this->withToken($token)->patchJson($this->url, ['apelido' => null])->assertOk()->assertJsonPath('data.finais.0.apelido', null);
});

it('os 4 dígitos não mudam', function () {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->patchJson($this->url, ['final' => '1111'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.final.0', 'Os 4 dígitos não mudam: apague e cadastre outro número.');

    expect($this->final->fresh()?->final)->toBe('5678');
});

it('responde 404 para número de outro cartão e cartão de outro usuário', function (string $caso) {
    $deOutroUsuario = Cartao::factory()->create();
    $finalAlheio    = CartaoFinal::factory()->for($deOutroUsuario)->create();
    $outroCartao    = Cartao::factory()->for($this->usuario)->create();

    [$url, $code] = match ($caso) {
        'número de outro cartão'  => ["/v1/cartoes/{$outroCartao->id}/finais/{$this->final->id}", 'CARTAO_FINAL_NAO_ENCONTRADO'],
        'cartão de outro usuário' => ["/v1/cartoes/{$deOutroUsuario->id}/finais/{$finalAlheio->id}", 'CARTAO_NAO_ENCONTRADO'],
    };

    $this->withToken(tokenDeUsuario($this->usuario))
        ->patchJson($url, ['apelido' => 'x'])
        ->assertNotFound()
        ->assertJsonPath('code', $code);

    expect($this->final->fresh()?->apelido)->toBe('Uber')
        ->and($finalAlheio->fresh()?->apelido)->not->toBe('x');
})->with(['número de outro cartão', 'cartão de outro usuário']);
