<?php

use App\Models\{Banco, Cartao, CartaoFinal, Categoria, Lancamento, User};
use App\Services\ParcelamentoService;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-15 12:00:00', 'America/Sao_Paulo'));
    $this->usuario  = User::factory()->create();
    $this->cartao   = Cartao::factory()->for($this->usuario)->for(Banco::factory()->create(['slug' => 'nubank']))->fechaNoDia(28)->create();
    $this->fisico   = CartaoFinal::factory()->for($this->cartao)->create(['final' => '4821']);
    $this->virtual  = CartaoFinal::factory()->for($this->cartao)->virtual('Loja')->create(['final' => '9999']);
    $this->cartaoC6 = Cartao::factory()->for($this->usuario)->for(Banco::factory()->create(['slug' => 'c6']))->fechaNoDia(5)->create();
    Categoria::factory()->create(['slug' => 'compras']);
    $this->parcelas = app(ParcelamentoService::class)->parcelar([
        'user_id'         => $this->usuario->id, 'banco_id' => $this->cartao->banco_id, 'cartao_id' => $this->cartao->id,
        'cartao_final_id' => $this->fisico->id, 'descricao' => 'Notebook', 'valor' => 300000, 'data' => '2026-12-10',
    ], 3);
    $this->uuid = $this->parcelas[0]->parcelamento;
    $this->ids  = collect($this->parcelas)->pluck('id')->all();
});

it('bloqueia sem autenticação', function () {
    $this->patchJson("/v1/parcelamentos/{$this->uuid}", ['descricao' => 'X'])->assertUnauthorized();
});

it('muda descrição, categoria, hora e número em todas as parcelas, sem refazer o plano', function () {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->patchJson("/v1/parcelamentos/{$this->uuid}", ['descricao' => 'Notebook novo', 'categoria' => 'compras', 'hora' => '10:00', 'final' => $this->virtual->id])
        ->assertOk()
        ->assertJsonPath('data.descricao', 'Notebook novo')
        ->assertJsonPath('data.categoria.slug', 'compras')
        ->assertJsonPath('data.final.final', '9999')
        ->assertJsonPath('data.itens.*.id', $this->ids)
        ->assertJsonPath('data.itens.*.valor', [100000, 100000, 100000]);

    expect(Lancamento::query()->where('parcelamento', $this->uuid)->pluck('descricao')->unique()->all())->toBe(['Notebook novo']);
});

it('refaz o plano ao mudar o valor e as parcelas, com o mesmo uuid', function () {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->patchJson("/v1/parcelamentos/{$this->uuid}", ['valor' => 100000, 'parcelas' => 4])
        ->assertOk()
        ->assertJsonPath('data.id', $this->uuid)
        ->assertJsonPath('data.valor_total', 100000)
        ->assertJsonPath('data.parcelas', 4)
        ->assertJsonPath('data.itens.*.valor', [25000, 25000, 25000, 25000])
        ->assertJsonPath('data.itens.*.competencia', ['2026-12', '2027-01', '2027-02', '2027-03'])
        ->assertJsonPath('data.descricao', 'Notebook')
        ->assertJsonPath('data.final.final', '4821');

    expect(Lancamento::query()->where('parcelamento', $this->uuid)->count())->toBe(4)
        ->and(Lancamento::onlyTrashed()->whereIn('id', $this->ids)->count())->toBe(3);
});

it('refaz o plano ao mudar a data e o cartão (o banco segue o cartão)', function () {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->patchJson("/v1/parcelamentos/{$this->uuid}", ['data' => '2026-12-06', 'cartao' => $this->cartaoC6->id])
        ->assertOk()
        ->assertJsonPath('data.banco', 'c6')
        ->assertJsonPath('data.final', null)
        ->assertJsonPath('data.itens.*.competencia', ['2027-01', '2027-02', '2027-03']);
});

it('o quanto devo acompanha o novo plano', function () {
    $token = tokenDeUsuario($this->usuario);

    $this->withToken($token)->patchJson("/v1/parcelamentos/{$this->uuid}", ['valor' => 90000])->assertOk();

    $this->withToken($token)->getJson('/v1/painel/quanto-devo')
        ->assertOk()
        ->assertJsonPath('data.total_faturas', 90000);
});

it('recusa dados inválidos sem mudar nada', function (array $corpo, string $campo) {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->patchJson("/v1/parcelamentos/{$this->uuid}", $corpo)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($campo);

    expect(Lancamento::query()->where('parcelamento', $this->uuid)->pluck('id')->all())->toBe($this->ids);
})->with([
    'natureza'           => [['natureza' => 'receita'], 'natureza'],
    'meio'               => [['meio' => 'pix'], 'meio'],
    'fatura paga'        => [['fatura_paga' => ['cartao' => 1, 'competencia' => '2026-11']], 'fatura_paga'],
    'parcelas 1'         => [['parcelas' => 1], 'parcelas'],
    'valor negativo'     => [['valor' => -100], 'parcelas'],
    'V8 centavos demais' => [['valor' => 2], 'valor'],
    'número de outro'    => [['final' => 99999], 'final'],
    'banco de outro'     => [['banco' => 'c6'], 'banco'],
]);

it('responde 404 para compra de outro usuário ou apagada', function (string $caso) {
    $usuario = $caso === 'outro usuário' ? User::factory()->create() : $this->usuario;

    if ($caso === 'apagada') {
        collect($this->parcelas)->each->delete();
    }

    $this->withToken(tokenDeUsuario($usuario))
        ->patchJson("/v1/parcelamentos/{$this->uuid}", ['valor' => 1000])
        ->assertNotFound()
        ->assertJsonPath('code', 'PARCELAMENTO_NAO_ENCONTRADO');

    expect(Lancamento::withTrashed()->where('parcelamento', $this->uuid)->sum('valor'))->toEqual(300000);
})->with(['outro usuário', 'apagada']);

it('se o novo plano falhar, as parcelas antigas continuam (transação)', function () {
    expect(fn () => app(ParcelamentoService::class)->replanejar($this->uuid, [
        'user_id'   => $this->usuario->id, 'banco_id' => $this->cartao->banco_id, 'cartao_id' => $this->cartao->id,
        'descricao' => 'Notebook', 'valor' => 300000, 'data' => '2026-12-10',
    ], 1))->toThrow(InvalidArgumentException::class);

    expect(Lancamento::query()->where('parcelamento', $this->uuid)->pluck('id')->all())->toBe($this->ids);
});
