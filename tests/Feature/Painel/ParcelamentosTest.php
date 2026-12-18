<?php

use App\Models\{Banco, Cartao, CartaoFinal, Categoria, Lancamento, User};
use Illuminate\Support\{Carbon, Str};

/**
 * Cria as parcelas informadas de uma compra parcelada (as que faltarem são as que o banco não mandou).
 *
 * @param array<int, string> $datas número da parcela => data
 */
function compraParcelada(Cartao $cartao, string $descricao, int $total, int $valor, array $datas, array $extra = []): string
{
    $uuid = (string) Str::uuid();

    foreach ($datas as $numero => $data) {
        Lancamento::factory()->noCartao($cartao)->create([
            'descricao'    => $descricao,
            'parcelamento' => $uuid,
            'parcela'      => $numero,
            'parcelas'     => $total,
            'valor'        => $valor,
            'data'         => $data,
            ...$extra,
        ]);
    }

    return $uuid;
}

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-15 12:00:00', 'America/Sao_Paulo'));
    $this->user   = User::factory()->create();
    $this->nubank = Banco::factory()->create(['slug' => 'nubank-teste', 'nome' => 'Nubank teste']);
    $this->c6     = Banco::factory()->create(['slug' => 'c6-teste', 'nome' => 'C6 teste']);
    // Fecha dia 28: compra no dia 10 cai na fatura do próprio mês.
    $this->cartao = Cartao::factory()->for($this->user)->create(['banco_id' => $this->nubank->id, 'nome' => 'Nubank', 'dia_fechamento' => 28]);
    // Fecha dia 5: compra no dia 10 cai na fatura do mês seguinte.
    $this->outro = Cartao::factory()->for($this->user)->create(['banco_id' => $this->c6->id, 'nome' => 'C6', 'dia_fechamento' => 5]);
    $this->token = tokenDeUsuario($this->user);
});

it('bloqueia sem autenticação', function () {
    $this->getJson('/v1/painel/parcelamentos')->assertUnauthorized();
});

it('mostra a compra manual com as parcelas que já caíram e as futuras, e os totais', function () {
    $categoria = Categoria::factory()->create(['nome' => 'Compras']);
    $final     = CartaoFinal::factory()->for($this->cartao)->create(['final' => '4821', 'apelido' => 'Físico']);
    $uuid      = compraParcelada($this->cartao, 'Notebook', 3, 10000, [1 => '2026-11-10', 2 => '2026-12-10', 3 => '2027-01-10'], ['categoria_id' => $categoria->id, 'cartao_final_id' => $final->id]);
    $ids       = Lancamento::query()->where('parcelamento', $uuid)->orderBy('parcela')->pluck('id');

    $this->withToken($this->token)->getJson('/v1/painel/parcelamentos')
        ->assertOk()
        ->assertExactJson(['data' => [
            'banco'   => null,
            'mes'     => null,
            'totais'  => ['mes' => '2026-12', 'proximo_mes' => '2027-01', 'parcelas_do_mes' => 10000, 'parcelas_do_proximo' => 10000, 'falta_pagar' => 10000],
            'compras' => [[
                'id'                 => $uuid,
                'descricao'          => 'Notebook',
                'categoria'          => 'Compras',
                'banco'              => 'nubank-teste',
                'cartao'             => ['id' => $this->cartao->id, 'nome' => 'Nubank'],
                'final'              => ['final' => '4821', 'apelido' => 'Físico'],
                'data_compra'        => '2026-11-10',
                'valor_parcela'      => 10000,
                'valor_total'        => 30000,
                'total_parcelas'     => 3,
                'pagas'              => 2,
                'restantes'          => 1,
                'valor_restante'     => 10000,
                'quitado'            => false,
                'proxima_data'       => '2027-01-10',
                'proxima_prevista'   => false,
                'ultima_data'        => '2027-01-10',
                'parcelas_previstas' => 0,
                'parcela_no_mes'     => null,
                'historico'          => [
                    ['numero' => 1, 'data' => '2026-11-10', 'mes_fatura' => '2026-11', 'valor' => 10000, 'situacao' => 'lancada', 'lancamento' => $ids[0]],
                    ['numero' => 2, 'data' => '2026-12-10', 'mes_fatura' => '2026-12', 'valor' => 10000, 'situacao' => 'lancada', 'lancamento' => $ids[1]],
                    ['numero' => 3, 'data' => '2027-01-10', 'mes_fatura' => '2027-01', 'valor' => 10000, 'situacao' => 'futura', 'lancamento' => $ids[2]],
                ],
            ]],
        ]]);
});

it('calcula as parcelas que o banco não mandou: sem dado antes e prevista depois', function () {
    // Cartão que fecha dia 5: a parcela do dia 10 cai na fatura do mês seguinte.
    compraParcelada($this->outro, 'Geladeira', 10, 5000, [4 => '2026-12-10', 5 => '2027-01-10']);

    $compra = $this->withToken($this->token)->getJson('/v1/painel/parcelamentos')->assertOk()->json('data.compras.0');

    expect(collect($compra['historico'])->map(fn (array $h): string => "{$h['numero']} {$h['data']} {$h['mes_fatura']} {$h['situacao']}")->all())->toBe([
        '1 2026-09-10 2026-10 sem_dado',
        '2 2026-10-10 2026-11 sem_dado',
        '3 2026-11-10 2026-12 sem_dado',
        '4 2026-12-10 2027-01 lancada',
        '5 2027-01-10 2027-02 futura',
        '6 2027-02-10 2027-03 prevista',
        '7 2027-03-10 2027-04 prevista',
        '8 2027-04-10 2027-05 prevista',
        '9 2027-05-10 2027-06 prevista',
        '10 2027-06-10 2027-07 prevista',
    ])
        ->and($compra)->toMatchArray([
            'data_compra'        => '2026-09-10',
            'valor_total'        => 50000,
            'pagas'              => 4,
            'restantes'          => 6,
            'valor_restante'     => 30000,
            'quitado'            => false,
            'proxima_data'       => '2027-01-10',
            'proxima_prevista'   => false,
            'ultima_data'        => '2027-06-10',
            'parcelas_previstas' => 5,
        ])
        ->and(collect($compra['historico'])->whereNull('lancamento')->count())->toBe(8);
});

it('marca como prevista a próxima parcela quando ela ainda não veio do banco', function () {
    compraParcelada($this->cartao, 'Sofá', 4, 20000, [1 => '2026-11-10', 2 => '2026-12-10']);

    $compra = $this->withToken($this->token)->getJson('/v1/painel/parcelamentos')->json('data.compras.0');

    expect($compra)->toMatchArray(['proxima_data' => '2027-01-10', 'proxima_prevista' => true, 'parcelas_previstas' => 2, 'valor_restante' => 40000]);
});

it('esconde a compra quitada sem mês e mostra com o mês da última parcela', function () {
    compraParcelada($this->cartao, 'Fone', 2, 7500, [1 => '2026-10-10', 2 => '2026-11-10']);
    compraParcelada($this->cartao, 'Notebook', 3, 10000, [1 => '2026-11-10', 2 => '2026-12-10', 3 => '2027-01-10']);

    $semMes = $this->withToken($this->token)->getJson('/v1/painel/parcelamentos')->assertOk();
    expect(collect($semMes->json('data.compras'))->pluck('descricao')->all())->toBe(['Notebook'])
        ->and($semMes->json('data.totais.falta_pagar'))->toBe(10000);

    $novembro = $this->withToken($this->token)->getJson('/v1/painel/parcelamentos?mes=2026-11')->assertOk();
    expect($novembro->json('data.mes'))->toBe('2026-11')
        // Ordem: pela próxima parcela; a quitada (sem próxima) vai para o fim.
        ->and(collect($novembro->json('data.compras'))->mapWithKeys(fn (array $c): array => [$c['descricao'] => $c['parcela_no_mes']])->all())->toBe([
            'Notebook' => ['numero' => 1, 'valor' => 10000, 'situacao' => 'lancada'],
            'Fone'     => ['numero' => 2, 'valor' => 7500, 'situacao' => 'lancada'],
        ])
        ->and($novembro->json('data.totais'))->toBe(['mes' => '2026-11', 'proximo_mes' => '2026-12', 'parcelas_do_mes' => 17500, 'parcelas_do_proximo' => 10000, 'falta_pagar' => 10000]);

    $marco = $this->withToken($this->token)->getJson('/v1/painel/parcelamentos?mes=2027-03')->assertOk();
    expect($marco->json('data.compras'))->toBe([])
        ->and($marco->json('data.totais.parcelas_do_mes'))->toBe(0);
});

it('filtra pelo banco e soma só as compras dele', function () {
    compraParcelada($this->cartao, 'Notebook', 3, 10000, [1 => '2026-11-10', 2 => '2026-12-10', 3 => '2027-01-10']);
    compraParcelada($this->outro, 'Geladeira', 2, 5000, [1 => '2026-12-10', 2 => '2027-01-10']);

    $resposta = $this->withToken($this->token)->getJson('/v1/painel/parcelamentos?banco=c6-teste')->assertOk();

    expect($resposta->json('data.banco'))->toBe('c6-teste')
        ->and(collect($resposta->json('data.compras'))->pluck('descricao')->all())->toBe(['Geladeira'])
        ->and($resposta->json('data.totais.falta_pagar'))->toBe(5000);
});

it('recusa banco que não existe e mês inválido', function () {
    $this->withToken($this->token)->getJson('/v1/painel/parcelamentos?banco=nao-existe')
        ->assertNotFound()
        ->assertJsonPath('code', 'BANCO_NAO_ENCONTRADO');

    $this->withToken($this->token)->getJson('/v1/painel/parcelamentos?mes=2026-13')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('mes');
});

it('ignora compras de outro usuário, gastos à vista e lançamentos que não são gasto', function () {
    $outroUsuario = Cartao::factory()->create(['banco_id' => $this->nubank->id]);
    compraParcelada($outroUsuario, 'De outra pessoa', 2, 5000, [1 => '2026-12-10', 2 => '2027-01-10']);
    Lancamento::factory()->noCartao($this->cartao)->create(['descricao' => 'À vista', 'data' => '2026-12-10']);
    Lancamento::factory()->noCartao($this->cartao)->estorno()->create(['parcelamento' => (string) Str::uuid(), 'parcela' => 1, 'parcelas' => 2]);

    $this->withToken($this->token)->getJson('/v1/painel/parcelamentos')
        ->assertOk()
        ->assertExactJson(['data' => [
            'banco'   => null,
            'mes'     => null,
            'totais'  => ['mes' => '2026-12', 'proximo_mes' => '2027-01', 'parcelas_do_mes' => 0, 'parcelas_do_proximo' => 0, 'falta_pagar' => 0],
            'compras' => [],
        ]]);
});

it('parcelas do mês somam todas as parcelas da compra na mesma fatura (correção 19)', function () {
    // Fecha dia 28: as parcelas de 01/12 e 27/12 caem as duas na fatura de dezembro.
    compraParcelada($this->cartao, 'Duas na fatura', 4, 10000, [1 => '2026-11-01', 2 => '2026-12-01', 3 => '2026-12-27', 4 => '2027-01-27']);

    $this->withToken(tokenDeUsuario($this->user))
        ->getJson('/v1/painel/parcelamentos')
        ->assertOk()
        ->assertJsonPath('data.totais.parcelas_do_mes', 20000);
});

it('ordena do maior "falta pagar" para o menor, com a quitada no fim (correção 19)', function () {
    compraParcelada($this->cartao, 'Pequena', 2, 5000, [1 => '2026-12-10', 2 => '2027-01-10']);          // falta 50,00
    compraParcelada($this->cartao, 'Grande', 10, 20000, [1 => '2026-12-10', 2 => '2027-01-10']);         // falta 1.800,00
    compraParcelada($this->cartao, 'Média', 4, 30000, [1 => '2026-11-10', 2 => '2026-12-10']);           // falta 600,00
    compraParcelada($this->cartao, 'Empate cedo', 2, 5000, [1 => '2026-11-10', 2 => '2026-12-27']);     // falta 50,00, vence antes
    compraParcelada($this->cartao, 'Quitada', 2, 99000, [1 => '2026-11-10', 2 => '2026-12-10']);        // falta 0

    $descricoes = fn (string $url) => collect($this->withToken($this->token)->getJson($url)->assertOk()->json('data.compras'))->pluck('descricao')->all();

    expect($descricoes('/v1/painel/parcelamentos'))->toBe(['Grande', 'Média', 'Empate cedo', 'Pequena'])
        ->and($descricoes('/v1/painel/parcelamentos?mes=2026-12'))->toBe(['Grande', 'Média', 'Empate cedo', 'Pequena', 'Quitada']);
});
