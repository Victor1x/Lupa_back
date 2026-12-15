<?php

use App\Models\{Banco, Cartao, CartaoFinal, Categoria, Lancamento, User};
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-15 12:00:00', 'America/Sao_Paulo'));
    $this->usuario     = User::factory()->create();
    $this->nubank      = Banco::factory()->create(['slug' => 'nubank']);
    $this->c6          = Banco::factory()->create(['slug' => 'c6']);
    $this->cartao      = Cartao::factory()->for($this->usuario)->for($this->nubank)->fechaNoDia(28)->create(['nome' => 'Nubank Ultravioleta']);
    $this->uber        = CartaoFinal::factory()->for($this->cartao)->virtual('Uber')->create(['final' => '5678']);
    $this->outroCartao = Cartao::factory()->for($this->usuario)->for($this->c6)->fechaNoDia(15)->create();
    Categoria::factory()->create(['slug' => 'transporte', 'nome' => 'Transporte']);

    $this->corpo = fn (array $mudancas = []): array => [...[
        'data'      => '2026-12-10',
        'hora'      => '19:30',
        'descricao' => 'Uber',
        'valor'     => 3890,
        'natureza'  => 'gasto',
        'meio'      => 'cartao',
        'banco'     => 'nubank',
        'cartao'    => $this->cartao->id,
        'final'     => $this->uber->id,
        'categoria' => 'transporte',
    ], ...$mudancas];
});

it('bloqueia sem autenticação', function () {
    $this->postJson('/v1/lancamentos', ($this->corpo)())->assertUnauthorized();
    expect(Lancamento::query()->count())->toBe(0);
});

it('cria o gasto no cartão e responde 201 com o contrato', function () {
    $resposta = $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson('/v1/lancamentos', ($this->corpo)(['descricao' => '  Uber  ']))
        ->assertCreated();

    $id = $resposta->json('data.id');

    $resposta->assertExactJson(['data' => [
        'id'           => $id,
        'data'         => '2026-12-10',
        'hora'         => '19:30',
        'descricao'    => 'Uber',
        'valor'        => 3890,
        'natureza'     => 'gasto',
        'meio'         => 'cartao',
        'banco'        => 'nubank',
        'competencia'  => '2026-12',
        'cartao'       => ['id' => $this->cartao->id, 'nome' => 'Nubank Ultravioleta'],
        'final'        => ['id' => $this->uber->id, 'final' => '5678', 'virtual' => true, 'apelido' => 'Uber'],
        'categoria'    => ['slug' => 'transporte', 'nome' => 'Transporte', 'cor' => Categoria::query()->sole()->cor, 'icone' => '🏷️'],
        'parcelamento' => null,
        'fatura_paga'  => null,
        'origem'       => 'manual',
        'conexao_id'   => null,
    ]]);

    expect(Lancamento::query()->findOrFail($id)->user_id)->toBe($this->usuario->id);
});

it('calcula a competência: no dia do fechamento vai para o mês seguinte', function () {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson('/v1/lancamentos', ($this->corpo)(['data' => '2026-12-28']))
        ->assertCreated()
        ->assertJsonPath('data.competencia', '2027-01');
});

it('ignora user_id, competencia e parcelamento do corpo', function () {
    $outro = User::factory()->create();

    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson('/v1/lancamentos', ($this->corpo)(['user_id' => $outro->id, 'competencia' => '2030-01', 'parcelamento' => 'x']))
        ->assertCreated()
        ->assertJsonPath('data.competencia', '2026-12')
        ->assertJsonPath('data.parcelamento', null);

    expect(Lancamento::query()->sole()->user_id)->toBe($this->usuario->id);
});

it('completa o cartão pelo número e o banco pelo cartão', function () {
    $corpo = ($this->corpo)();
    unset($corpo['cartao'], $corpo['banco']);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson('/v1/lancamentos', $corpo)
        ->assertCreated()
        ->assertJsonPath('data.cartao.id', $this->cartao->id)
        ->assertJsonPath('data.banco', 'nubank');
});

it('cria um pix sem cartão e uma receita sem categoria', function () {
    $token = tokenDeUsuario($this->usuario);

    $this->withToken($token)
        ->postJson('/v1/lancamentos', ($this->corpo)(['meio' => 'pix', 'cartao' => null, 'final' => null]))
        ->assertCreated()
        ->assertJsonPath('data.cartao', null)
        ->assertJsonPath('data.hora', '19:30');

    $this->withToken($token)
        ->postJson('/v1/lancamentos', ($this->corpo)(['natureza' => 'receita', 'meio' => 'pix', 'cartao' => null, 'final' => null, 'categoria' => null, 'valor' => 500000, 'hora' => null]))
        ->assertCreated()
        ->assertJsonPath('data.categoria', null)
        ->assertJsonPath('data.hora', null);
});

it('aceita estorno (gasto negativo)', function () {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson('/v1/lancamentos', ($this->corpo)(['valor' => -1500, 'descricao' => 'Estorno']))
        ->assertCreated()
        ->assertJsonPath('data.valor', -1500);
});

it('cria o pagamento de fatura ligado à fatura', function () {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson('/v1/lancamentos', ($this->corpo)([
            'natureza'    => 'pagamento_fatura', 'meio' => 'debito', 'cartao' => null, 'final' => null, 'categoria' => null,
            'valor'       => 60000, 'descricao' => 'Fatura Nubank',
            'fatura_paga' => ['cartao' => $this->cartao->id, 'competencia' => '2026-11'],
        ]))
        ->assertCreated()
        ->assertJsonPath('data.fatura_paga', ['cartao_id' => $this->cartao->id, 'competencia' => '2026-11']);
});

it('recusa dados inválidos com 422 no campo certo', function (Closure $mudancas, string $campo) {
    $corpo = ($this->corpo)($mudancas->call($this));
    $corpo = array_filter($corpo, fn ($valor) => $valor !== '__sem__');

    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson('/v1/lancamentos', $corpo)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($campo);

    expect(Lancamento::query()->count())->toBe(0);
})->with([
    'sem data'                          => [fn () => ['data' => '__sem__'], 'data'],
    'data inválida'                     => [fn () => ['data' => '2026-02-30'], 'data'],
    'data antes de 2000'                => [fn () => ['data' => '1999-12-31'], 'data'],
    'data mais de 1 ano à frente'       => [fn () => ['data' => '2027-12-16'], 'data'],
    'hora inválida'                     => [fn () => ['hora' => '25:00'], 'hora'],
    'sem descrição'                     => [fn () => ['descricao' => '__sem__'], 'descricao'],
    'descrição longa'                   => [fn () => ['descricao' => str_repeat('a', 151)], 'descricao'],
    'valor zero'                        => [fn () => ['valor' => 0], 'valor'],
    'valor quebrado'                    => [fn () => ['valor' => 10.5], 'valor'],
    'natureza desconhecida'             => [fn () => ['natureza' => 'xyz'], 'natureza'],
    'meio desconhecido'                 => [fn () => ['meio' => 'xyz'], 'meio'],
    'sem banco nem cartão'              => [fn () => ['banco' => '__sem__', 'cartao' => '__sem__', 'final' => '__sem__', 'meio' => 'pix'], 'banco'],
    'banco inexistente'                 => [fn () => ['banco' => 'xyz'], 'banco'],
    'cartão de outro usuário'           => [fn () => ['cartao' => Cartao::factory()->create()->id, 'final' => '__sem__'], 'cartao'],
    'número de outro usuário'           => [fn () => ['final' => CartaoFinal::factory()->create()->id, 'cartao' => '__sem__'], 'final'],
    'categoria inexistente'             => [fn () => ['categoria' => 'xyz'], 'categoria'],
    'V1 cartão sem cartão'              => [fn () => ['cartao' => '__sem__', 'final' => '__sem__'], 'cartao'],
    'V1 pix com cartão'                 => [fn () => ['meio' => 'pix'], 'cartao'],
    'V2 número de outro cartão'         => [fn () => ['cartao' => $this->outroCartao->id, 'banco' => 'c6'], 'final'],
    'V3 cartão de outro banco'          => [fn () => ['banco' => 'c6'], 'banco'],
    'V4 categoria em receita'           => [fn () => ['natureza' => 'receita', 'meio' => 'pix', 'cartao' => '__sem__', 'final' => '__sem__'], 'categoria'],
    'V5 negativo em receita'            => [fn () => ['natureza' => 'receita', 'meio' => 'pix', 'cartao' => '__sem__', 'final' => '__sem__', 'categoria' => '__sem__', 'valor' => -100], 'valor'],
    'V6 pagamento sem fatura'           => [fn () => ['natureza' => 'pagamento_fatura', 'meio' => 'debito', 'cartao' => '__sem__', 'final' => '__sem__', 'categoria' => '__sem__'], 'fatura_paga'],
    'V6 fatura em gasto'                => [fn () => ['fatura_paga' => ['cartao' => $this->cartao->id, 'competencia' => '2026-11']], 'fatura_paga'],
    'fatura de cartão de outro usuário' => [fn () => ['natureza' => 'pagamento_fatura', 'meio' => 'debito', 'cartao' => '__sem__', 'final' => '__sem__', 'categoria' => '__sem__', 'fatura_paga' => ['cartao' => Cartao::factory()->create()->id, 'competencia' => '2026-11']], 'fatura_paga.cartao'],
    'mês da fatura inválido'            => [fn () => ['natureza' => 'pagamento_fatura', 'meio' => 'debito', 'cartao' => '__sem__', 'final' => '__sem__', 'categoria' => '__sem__', 'fatura_paga' => ['cartao' => $this->cartao->id, 'competencia' => '2026-13']], 'fatura_paga.competencia'],
    'parcelas 1'                        => [fn () => ['parcelas' => 1], 'parcelas'],
    'parcelas 49'                       => [fn () => ['parcelas' => 49], 'parcelas'],
    'V7 parcelado no pix'               => [fn () => ['meio' => 'pix', 'cartao' => '__sem__', 'final' => '__sem__', 'parcelas' => 3], 'parcelas'],
    'V7 estorno parcelado'              => [fn () => ['valor' => -3000, 'parcelas' => 3], 'parcelas'],
    'V8 parcela de zero centavo'        => [fn () => ['valor' => 2, 'parcelas' => 3], 'valor'],
]);

it('dá as mensagens em português', function () {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson('/v1/lancamentos', ($this->corpo)(['meio' => 'pix']))
        ->assertUnprocessable()
        ->assertJsonPath('errors.cartao.0', 'Só compra no cartão pode ter cartão ou número do cartão.');
});

it('cria a compra parcelada: uma parcela por mês, resto na 1ª', function () {
    $resposta = $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson('/v1/lancamentos', ($this->corpo)(['descricao' => 'Notebook', 'valor' => 100000, 'parcelas' => 3, 'data' => '2026-12-29']))
        ->assertCreated()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('data.*.valor', [33334, 33333, 33333])
        ->assertJsonPath('data.*.competencia', ['2027-01', '2027-02', '2027-03'])
        ->assertJsonPath('data.*.parcelamento.parcela', [1, 2, 3]);

    $uuid = $resposta->json('data.0.parcelamento.id');
    expect(Lancamento::query()->where('parcelamento', $uuid)->count())->toBe(3)
        ->and(Lancamento::query()->where('parcelamento', $uuid)->pluck('cartao_final_id')->unique()->all())->toBe([$this->uber->id]);
});

it('aparece no resumo e no quanto devo', function () {
    $token = tokenDeUsuario($this->usuario);
    $this->withToken($token)->postJson('/v1/lancamentos', ($this->corpo)())->assertCreated();

    $this->withToken($token)->getJson('/v1/painel/resumo?mes=2026-12')
        ->assertOk()
        ->assertJsonPath('data.gastos', 3890);

    $this->withToken($token)->getJson('/v1/painel/quanto-devo')
        ->assertOk()
        ->assertJsonPath('data.total_faturas', 3890);
});
