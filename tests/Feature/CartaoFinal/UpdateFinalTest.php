<?php

use App\Models\{Cartao, CartaoFinal, Categoria, Lancamento, User};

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

describe('categoria do número (20)', function () {
    beforeEach(function () {
        $this->transporte = Categoria::factory()->create(['slug' => 'transporte-teste', 'nome' => 'Transporte']);
        $this->outra      = Categoria::factory()->create(['slug' => 'compras-teste', 'nome' => 'Compras']);
        $this->corrida    = Lancamento::factory()->for($this->usuario)->noCartao($this->cartao)->comFinal($this->final)->daCategoria($this->outra)->create();
        $this->semCat     = Lancamento::factory()->for($this->usuario)->noCartao($this->cartao)->comFinal($this->final)->daCategoria(null)->create();
        $this->estorno    = Lancamento::factory()->for($this->usuario)->noCartao($this->cartao)->comFinal($this->final)->estorno()->daCategoria($this->outra)->create();
        $outroNumero      = CartaoFinal::factory()->for($this->cartao)->create(['final' => '1111']);
        $this->deOutro    = Lancamento::factory()->for($this->usuario)->noCartao($this->cartao)->comFinal($outroNumero)->daCategoria($this->outra)->create();
    });

    it('define a categoria e muda os gastos já gravados daquele número, estornos inclusive', function () {
        $this->withToken(tokenDeUsuario($this->usuario))
            ->patchJson($this->url, ['categoria' => 'transporte-teste'])
            ->assertOk()
            ->assertJsonPath('meta.recategorizados', 3)
            ->assertJsonPath('data.finais.1.categoria', ['slug' => 'transporte-teste', 'nome' => 'Transporte']);

        expect($this->corrida->fresh()->categoria_id)->toBe($this->transporte->id)
            ->and($this->semCat->fresh()->categoria_id)->toBe($this->transporte->id)
            ->and($this->estorno->fresh()->categoria_id)->toBe($this->transporte->id)
            ->and($this->deOutro->fresh()->categoria_id)->toBe($this->outra->id);
    });

    it('tirar a categoria não muda os gastos', function () {
        $token = tokenDeUsuario($this->usuario);
        $this->withToken($token)->patchJson($this->url, ['categoria' => 'transporte-teste'])->assertOk();

        $this->withToken($token)->patchJson($this->url, ['categoria' => null])
            ->assertOk()
            ->assertJsonPath('meta.recategorizados', 0)
            ->assertJsonPath('data.finais.1.categoria', null);

        expect($this->corrida->fresh()->categoria_id)->toBe($this->transporte->id);
    });

    it('recusa categoria que não existe', function () {
        $this->withToken(tokenDeUsuario($this->usuario))
            ->patchJson($this->url, ['categoria' => 'nao-existe'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['categoria' => 'Essa categoria não existe.']);

        expect($this->final->fresh()->categoria_id)->toBeNull();
    });
});
