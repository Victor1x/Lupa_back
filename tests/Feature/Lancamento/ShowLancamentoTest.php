<?php

use App\Models\{Banco, Cartao, Lancamento, User};
use App\Services\ParcelamentoService;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-15 12:00:00', 'America/Sao_Paulo'));
    $this->usuario = User::factory()->create();
    $this->nubank  = Banco::factory()->create(['slug' => 'nubank']);
    $this->cartao  = Cartao::factory()->for($this->usuario)->for($this->nubank)->fechaNoDia(28)->create(['nome' => 'Nubank']);
});

it('bloqueia sem autenticação', function () {
    $lancamento = Lancamento::factory()->create();
    $this->getJson("/v1/lancamentos/{$lancamento->id}")->assertUnauthorized();
});

it('devolve o pagamento de fatura com a fatura paga', function () {
    $pagamento = Lancamento::factory()->pagaFatura($this->cartao, '2026-11')->create([
        'descricao' => 'Fatura Nubank', 'valor' => 60000, 'data' => '2026-12-06', 'hora' => null,
    ]);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson("/v1/lancamentos/{$pagamento->id}")
        ->assertOk()
        ->assertExactJson(['data' => [
            'id'           => $pagamento->id,
            'data'         => '2026-12-06',
            'hora'         => null,
            'descricao'    => 'Fatura Nubank',
            'valor'        => 60000,
            'natureza'     => 'pagamento_fatura',
            'meio'         => 'debito',
            'banco'        => 'nubank',
            'competencia'  => '2026-12',
            'cartao'       => null,
            'final'        => null,
            'categoria'    => null,
            'parcelamento' => null,
            'fatura_paga'  => ['cartao_id' => $this->cartao->id, 'competencia' => '2026-11'],
            'origem'       => 'manual',
            'conexao_id'   => null,
        ]]);
});

it('mostra a parcela com o parcelamento', function () {
    $parcelas = app(ParcelamentoService::class)->parcelar([
        'user_id'   => $this->usuario->id, 'banco_id' => $this->nubank->id, 'cartao_id' => $this->cartao->id,
        'descricao' => 'Notebook', 'valor' => 300000, 'data' => '2026-12-10',
    ], 3);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson("/v1/lancamentos/{$parcelas[1]->id}")
        ->assertOk()
        ->assertJsonPath('data.parcelamento', ['id' => $parcelas[1]->parcelamento, 'parcela' => 2, 'parcelas' => 3])
        ->assertJsonPath('data.competencia', '2027-01');
});

it('responde 404 para lançamento de outro usuário, apagado ou que não existe', function (string $caso) {
    $id = match ($caso) {
        'outro usuário' => Lancamento::factory()->create()->id,
        'apagado'       => tap(Lancamento::factory()->create(['user_id' => $this->usuario->id]))->delete()->id,
        'inexistente'   => 999999,
    };

    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson("/v1/lancamentos/{$id}")
        ->assertNotFound()
        ->assertExactJson(['message' => 'Lançamento não encontrado.', 'code' => 'LANCAMENTO_NAO_ENCONTRADO']);
})->with(['outro usuário', 'apagado', 'inexistente']);
