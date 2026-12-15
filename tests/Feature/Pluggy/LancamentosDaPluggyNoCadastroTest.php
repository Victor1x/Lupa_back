<?php

use App\Enums\{Meio, Natureza};
use App\Models\{Banco, Cartao, Categoria, Conexao, Lancamento, User};
use Illuminate\Support\{Carbon, Str};

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-15 12:00:00', 'America/Sao_Paulo'));
    $this->usuario = User::factory()->create();
    $this->nubank  = Banco::factory()->create(['slug' => 'nubank']);
    $this->conexao = Conexao::factory()->for($this->usuario)->create(['banco_id' => $this->nubank->id]);
    $this->cartao  = Cartao::factory()->for($this->usuario)->for($this->nubank)->fechaNoDia(28)->create();
    Categoria::factory()->create(['slug' => 'mercado']);
    $this->doBanco = Lancamento::factory()->for($this->usuario)->create([
        'banco_id'  => $this->nubank->id, 'conexao_id' => $this->conexao->id, 'pluggy_transaction_id' => (string) Str::uuid(),
        'descricao' => 'PIX ENVIADO', 'valor' => 5000, 'data' => '2026-12-10',
    ]);
    $this->token = tokenDeUsuario($this->usuario);
});

it('mostra a origem e a conexão', function () {
    $manual = Lancamento::factory()->for($this->usuario)->create(['banco_id' => $this->nubank->id]);

    $this->withToken($this->token)->getJson("/v1/lancamentos/{$this->doBanco->id}")
        ->assertOk()->assertJsonPath('data.origem', 'pluggy')->assertJsonPath('data.conexao_id', $this->conexao->id);
    $this->withToken($this->token)->getJson("/v1/lancamentos/{$manual->id}")
        ->assertOk()->assertJsonPath('data.origem', 'manual')->assertJsonPath('data.conexao_id', null);
});

it('recusa mudar o que vem do banco', function (string $campo, mixed $valor) {
    $this->withToken($this->token)
        ->patchJson("/v1/lancamentos/{$this->doBanco->id}", [$campo => $valor])
        ->assertUnprocessable()
        ->assertJsonPath("errors.{$campo}.0", 'Vem do banco: atualize pela conexão.');

    expect($this->doBanco->fresh()->valor)->toBe(5000);
})->with([
    'valor'  => ['valor', 1],
    'data'   => ['data', '2026-12-11'],
    'hora'   => ['hora', '10:00'],
    'banco'  => ['banco', 'nubank'],
    'cartao' => ['cartao', 1],
]);

it('deixa corrigir descrição, natureza e categoria', function () {
    $this->withToken($this->token)
        ->patchJson("/v1/lancamentos/{$this->doBanco->id}", ['descricao' => 'Feira', 'categoria' => 'mercado'])
        ->assertOk()->assertJsonPath('data.descricao', 'Feira')->assertJsonPath('data.categoria.slug', 'mercado');

    $this->withToken($this->token)
        ->patchJson("/v1/lancamentos/{$this->doBanco->id}", ['natureza' => 'entre_contas', 'categoria' => null])
        ->assertOk()->assertJsonPath('data.natureza', 'entre_contas');
});

it('pagamento da fatura de outro banco, vindo da Pluggy, aceita edição sem a fatura', function () {
    $this->doBanco->update(['natureza' => Natureza::PagamentoFatura, 'meio' => Meio::Boleto]);

    $this->withToken($this->token)
        ->patchJson("/v1/lancamentos/{$this->doBanco->id}", ['descricao' => 'Fatura do Itaú'])
        ->assertOk()->assertJsonPath('data.fatura_paga', null);
});

it('o lançamento manual continua exigindo a fatura no pagamento', function () {
    $manual = Lancamento::factory()->for($this->usuario)->create(['banco_id' => $this->nubank->id]);

    $this->withToken($this->token)
        ->patchJson("/v1/lancamentos/{$manual->id}", ['natureza' => 'pagamento_fatura', 'meio' => 'boleto'])
        ->assertUnprocessable()->assertJsonValidationErrors('fatura_paga');
});

it('compra parcelada da Pluggy: recusa valor e parcelas, aceita a descrição', function () {
    $uuid = (string) Str::uuid();

    foreach ([1, 2] as $parcela) {
        Lancamento::factory()->for($this->usuario)->noCartao($this->cartao)->create([
            'conexao_id'   => $this->conexao->id, 'pluggy_transaction_id' => (string) Str::uuid(),
            'parcelamento' => $uuid, 'parcela' => $parcela, 'parcelas' => 2, 'valor' => 5000, 'descricao' => 'Loja',
        ]);
    }

    $this->withToken($this->token)->patchJson("/v1/parcelamentos/{$uuid}", ['valor' => 20000])
        ->assertUnprocessable()->assertJsonPath('errors.valor.0', 'Vem do banco: atualize pela conexão.');
    $this->withToken($this->token)->patchJson("/v1/parcelamentos/{$uuid}", ['parcelas' => 3])
        ->assertUnprocessable()->assertJsonValidationErrors('parcelas');
    $this->withToken($this->token)->patchJson("/v1/parcelamentos/{$uuid}", ['descricao' => 'Loja de móveis'])->assertOk();

    expect(Lancamento::query()->where('parcelamento', $uuid)->pluck('descricao')->unique()->all())->toBe(['Loja de móveis']);
});

it('deixa apagar o lançamento da Pluggy', function () {
    $this->withToken($this->token)->deleteJson("/v1/lancamentos/{$this->doBanco->id}")->assertNoContent();

    expect($this->doBanco->fresh()->trashed())->toBeTrue()
        ->and($this->doBanco->fresh()->removido_no_banco)->toBeFalse();
});
