<?php

use App\Models\{Banco, Cartao, CartaoFinal, Categoria, User};
use App\Services\ParcelamentoService;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-15 12:00:00', 'America/Sao_Paulo'));
    $this->usuario  = User::factory()->create();
    $this->cartao   = Cartao::factory()->for($this->usuario)->for(Banco::factory()->create(['slug' => 'nubank']))->fechaNoDia(28)->create(['nome' => 'Nubank']);
    $this->fisico   = CartaoFinal::factory()->for($this->cartao)->create(['final' => '4821']);
    $this->compras  = Categoria::factory()->create(['slug' => 'compras', 'nome' => 'Compras', 'cor' => '#9333ea', 'icone' => '🛍️']);
    $this->parcelas = app(ParcelamentoService::class)->parcelar([
        'user_id'         => $this->usuario->id, 'banco_id' => $this->cartao->banco_id, 'cartao_id' => $this->cartao->id,
        'cartao_final_id' => $this->fisico->id, 'categoria_id' => $this->compras->id,
        'descricao'       => 'Notebook', 'valor' => 100000, 'data' => '2027-01-29',
    ], 3);
    $this->uuid = $this->parcelas[0]->parcelamento;
});

it('bloqueia sem autenticação', function () {
    $this->getJson("/v1/parcelamentos/{$this->uuid}")->assertUnauthorized();
});

it('devolve a compra com as parcelas', function () {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson("/v1/parcelamentos/{$this->uuid}")
        ->assertOk()
        ->assertExactJson(['data' => [
            'id'          => $this->uuid,
            'descricao'   => 'Notebook',
            'valor_total' => 100000,
            'parcelas'    => 3,
            'data_compra' => '2027-01-29',
            'hora'        => null,
            'banco'       => 'nubank',
            'cartao'      => ['id' => $this->cartao->id, 'nome' => 'Nubank'],
            'final'       => ['id' => $this->fisico->id, 'final' => '4821', 'virtual' => false, 'apelido' => null],
            'categoria'   => ['slug' => 'compras', 'nome' => 'Compras', 'cor' => '#9333ea', 'icone' => '🛍️'],
            'itens'       => [
                ['id' => $this->parcelas[0]->id, 'parcela' => 1, 'valor' => 33334, 'data' => '2027-01-29', 'competencia' => '2027-02'],
                ['id' => $this->parcelas[1]->id, 'parcela' => 2, 'valor' => 33333, 'data' => '2027-02-28', 'competencia' => '2027-03'],
                ['id' => $this->parcelas[2]->id, 'parcela' => 3, 'valor' => 33333, 'data' => '2027-03-29', 'competencia' => '2027-04'],
            ],
        ]]);
});

it('responde 404 para compra de outro usuário, apagada ou que não existe', function (string $caso) {
    $uuid = match ($caso) {
        'outro usuário' => $this->uuid,
        'apagada'       => tap($this->uuid, fn () => collect($this->parcelas)->each->delete()),
        'inexistente'   => '0d5c1b9e-0000-4000-8000-000000000000',
    };
    $usuario = $caso === 'outro usuário' ? User::factory()->create() : $this->usuario;

    $this->withToken(tokenDeUsuario($usuario))
        ->getJson("/v1/parcelamentos/{$uuid}")
        ->assertNotFound()
        ->assertExactJson(['message' => 'Compra parcelada não encontrada.', 'code' => 'PARCELAMENTO_NAO_ENCONTRADO']);
})->with(['outro usuário', 'apagada', 'inexistente']);

it('responde 404 de rota para id que não é uuid', function () {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson('/v1/parcelamentos/123')
        ->assertNotFound();
});
