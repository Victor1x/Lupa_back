<?php

use App\Models\{Banco, Cartao, CartaoFinal, Categoria, Lancamento, User};
use App\Services\ParcelamentoService;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-15 12:00:00', 'America/Sao_Paulo'));
    $this->usuario    = User::factory()->create();
    $this->nubank     = Banco::factory()->create(['slug' => 'nubank']);
    $this->c6         = Banco::factory()->create(['slug' => 'c6']);
    $this->cartao     = Cartao::factory()->for($this->usuario)->for($this->nubank)->fechaNoDia(28)->create();
    $this->uber       = CartaoFinal::factory()->for($this->cartao)->create(['final' => '5678']);
    $this->cartaoC6   = Cartao::factory()->for($this->usuario)->for($this->c6)->fechaNoDia(5)->create();
    $this->transporte = Categoria::factory()->create(['slug' => 'transporte']);
    $this->lancamento = Lancamento::factory()->comFinal($this->uber)->create([
        'descricao' => 'Uber', 'valor' => 3890, 'data' => '2026-12-10', 'hora' => '19:30', 'categoria_id' => $this->transporte->id,
    ]);
});

it('bloqueia sem autenticação', function () {
    $this->patchJson("/v1/lancamentos/{$this->lancamento->id}", ['valor' => 1])->assertUnauthorized();
});

it('muda só os campos enviados', function () {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->patchJson("/v1/lancamentos/{$this->lancamento->id}", ['valor' => 4200, 'categoria' => 'transporte'])
        ->assertOk()
        ->assertJsonPath('data.valor', 4200)
        ->assertJsonPath('data.categoria.slug', 'transporte')
        ->assertJsonPath('data.descricao', 'Uber')
        ->assertJsonPath('data.hora', '19:30')
        ->assertJsonPath('data.final.final', '5678');
});

it('recalcula a competência ao mudar a data', function () {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->patchJson("/v1/lancamentos/{$this->lancamento->id}", ['data' => '2026-12-29'])
        ->assertOk()
        ->assertJsonPath('data.competencia', '2027-01');
});

it('trocar o cartão descarta o número antigo e o banco segue o novo cartão', function () {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->patchJson("/v1/lancamentos/{$this->lancamento->id}", ['cartao' => $this->cartaoC6->id])
        ->assertOk()
        ->assertJsonPath('data.cartao.id', $this->cartaoC6->id)
        ->assertJsonPath('data.final', null)
        ->assertJsonPath('data.banco', 'c6')
        ->assertJsonPath('data.competencia', '2027-01');
});

it('vira pix ao tirar o cartão', function () {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->patchJson("/v1/lancamentos/{$this->lancamento->id}", ['meio' => 'pix', 'cartao' => null, 'final' => null])
        ->assertOk()
        ->assertJsonPath('data.meio', 'pix')
        ->assertJsonPath('data.cartao', null)
        ->assertJsonPath('data.banco', 'nubank');
});

it('confere as regras sobre o resultado final', function (array $corpo, string $campo) {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->patchJson("/v1/lancamentos/{$this->lancamento->id}", $corpo)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($campo);

    expect($this->lancamento->fresh())->valor->toBe(3890)->meio->value->toBe('cartao');
})->with([
    'pix com o cartão gravado'      => [['meio' => 'pix'], 'cartao'],
    'receita negativa'              => [['valor' => -10, 'natureza' => 'receita', 'meio' => 'pix', 'cartao' => null, 'categoria' => null], 'valor'],
    'receita com categoria gravada' => [['natureza' => 'receita', 'meio' => 'pix', 'cartao' => null], 'categoria'],
    'banco diferente do cartão'     => [['banco' => 'c6'], 'banco'],
    'parcelas no PATCH'             => [['parcelas' => 3], 'parcelas'],
]);

it('com o corpo vazio não muda nada', function () {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->patchJson("/v1/lancamentos/{$this->lancamento->id}", [])
        ->assertOk()
        ->assertJsonPath('data.valor', 3890);
});

it('responde 422 USE_PARCELAMENTO para uma parcela', function () {
    $parcelas = app(ParcelamentoService::class)->parcelar([
        'user_id'   => $this->usuario->id, 'banco_id' => $this->nubank->id, 'cartao_id' => $this->cartao->id,
        'descricao' => 'Notebook', 'valor' => 300000, 'data' => '2026-12-10',
    ], 3);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->patchJson("/v1/lancamentos/{$parcelas[0]->id}", ['descricao' => 'Outro'])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'USE_PARCELAMENTO')
        ->assertJsonPath('parcelamento', $parcelas[0]->parcelamento);

    expect($parcelas[0]->fresh()->descricao)->toBe('Notebook');
});

it('responde 404 para lançamento de outro usuário ou apagado, sem mudar nada', function (string $caso) {
    $alvo = match ($caso) {
        'outro usuário' => Lancamento::factory()->create(['valor' => 3890]),
        'apagado'       => tap($this->lancamento)->delete(),
    };

    $this->withToken(tokenDeUsuario($this->usuario))
        ->patchJson("/v1/lancamentos/{$alvo->id}", ['valor' => 1])
        ->assertNotFound()
        ->assertJsonPath('code', 'LANCAMENTO_NAO_ENCONTRADO');

    expect(Lancamento::withTrashed()->findOrFail($alvo->id)->valor)->toBe(3890);
})->with(['outro usuário', 'apagado']);
