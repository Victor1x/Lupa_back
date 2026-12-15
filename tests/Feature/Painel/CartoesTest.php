<?php

use App\Models\{Cartao, Lancamento, User};
use Database\Seeders\{AdminSeeder, DemoSeeder};
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-15 12:00:00', 'America/Sao_Paulo'));
    config(['auth.admin' => ['name' => 'Admin', 'username' => 'chefe', 'password' => senhaValida()]]);
    $this->seed(AdminSeeder::class);
    $this->seed(DemoSeeder::class);
    $this->admin = User::query()->where('username', 'chefe')->firstOrFail();
    $this->token = tokenDeUsuario($this->admin);
    $this->ids   = Cartao::query()->join('bancos', 'bancos.id', '=', 'cartoes.banco_id')->pluck('cartoes.id', 'bancos.slug');
});

it('bloqueia sem autenticação', function () {
    $this->getJson('/v1/painel/cartoes')
        ->assertUnauthorized()
        ->assertExactJson(['message' => 'Não autenticado.']);
});

it('devolve os cartões com compra no mês', function () {
    $this->withToken($this->token)
        ->getJson('/v1/painel/cartoes?mes=2026-12')
        ->assertOk()
        ->assertExactJson(['data' => [
            'mes'           => '2026-12',
            'banco'         => null,
            'total_faturas' => 56120,
            'cartoes'       => [
                [
                    'id'        => $this->ids['c6'], 'nome' => 'C6 Carbon', 'banco' => 'c6',
                    'limite'    => 1200000, 'dia_fechamento' => 15, 'dia_vencimento' => 20,
                    'fatura'    => 12000, 'em_aberto' => 12000, 'disponivel' => 1188000, 'uso_limite' => 1.0,
                    'sem_final' => 0, 'sem_final_quantidade' => 0, 'aviso' => null,
                    'finais'    => [
                        ['final' => '7310', 'virtual' => false, 'apelido' => null, 'valor' => 12000],
                    ],
                ],
                [
                    'id'        => $this->ids['nubank'], 'nome' => 'Nubank Ultravioleta', 'banco' => 'nubank',
                    'limite'    => 900000, 'dia_fechamento' => 28, 'dia_vencimento' => 6,
                    'fatura'    => 44120, 'em_aberto' => 359120, 'disponivel' => 540880, 'uso_limite' => 39.9,
                    'sem_final' => 0, 'sem_final_quantidade' => 0, 'aviso' => null,
                    'finais'    => [
                        ['final' => '4821', 'virtual' => false, 'apelido' => null, 'valor' => 45230],
                        ['final' => '1234', 'virtual' => true, 'apelido' => 'Compras online', 'valor' => -5000],
                        ['final' => '5678', 'virtual' => true, 'apelido' => 'Uber', 'valor' => 3890],
                    ],
                ],
            ],
        ]]);
});

it('filtra pelo banco', function () {
    $this->withToken($this->token)
        ->getJson('/v1/painel/cartoes?mes=2026-12&banco=nubank')
        ->assertOk()
        ->assertJsonPath('data.banco', 'nubank')
        ->assertJsonPath('data.total_faturas', 44120)
        ->assertJsonCount(1, 'data.cartoes')
        ->assertJsonCount(3, 'data.cartoes.0.finais');
});

it('usa a competência: em janeiro só aparece o Nubank', function () {
    $this->withToken($this->token)
        ->getJson('/v1/painel/cartoes?mes=2027-01')
        ->assertOk()
        ->assertJsonPath('data.total_faturas', 15000)
        ->assertJsonCount(1, 'data.cartoes')
        ->assertJsonPath('data.cartoes.0.banco', 'nubank')
        ->assertJsonPath('data.cartoes.0.finais.1', ['final' => '1234', 'virtual' => true, 'apelido' => 'Compras online', 'valor' => 15000]);
});

it('usa o mês atual de São Paulo quando o mês não vem', function () {
    Carbon::setTestNow(Carbon::parse('2027-01-01 02:30:00', 'UTC'));

    $this->withToken(tokenDeUsuario($this->admin))
        ->getJson('/v1/painel/cartoes')
        ->assertOk()
        ->assertJsonPath('data.mes', '2026-12');
});

it('não mostra cartões e compras de outro usuário', function () {
    $cartao = Cartao::factory()->fechaNoDia(28)->create();
    Lancamento::factory()->noCartao($cartao)->create(['data' => '2026-12-01', 'valor' => 99999]);

    $this->withToken($this->token)
        ->getJson('/v1/painel/cartoes?mes=2026-12')
        ->assertOk()
        ->assertJsonPath('data.total_faturas', 56120)
        ->assertJsonCount(2, 'data.cartoes');
});

it('valida o mês', function () {
    $this->withToken($this->token)
        ->getJson('/v1/painel/cartoes?mes=2026-13')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('mes');
});

it('responde 404 para banco que não existe', function () {
    $this->withToken($this->token)
        ->getJson('/v1/painel/cartoes?banco=xyz')
        ->assertNotFound()
        ->assertJsonPath('code', 'BANCO_NAO_ENCONTRADO');
});

it('responde 404 quando não há compra no cartão no mês', function (string $query) {
    $this->withToken($this->token)
        ->getJson("/v1/painel/cartoes?{$query}")
        ->assertNotFound()
        ->assertExactJson(['message' => 'Nenhuma compra no cartão neste mês.', 'code' => 'CARTOES_NAO_ENCONTRADOS']);
})->with([
    'mês sem compra no cartão'   => 'mes=2026-11',
    'banco sem compra no cartão' => 'mes=2026-12&banco=mercadopago',
]);

it('responde 404 para usuário sem cartão', function () {
    $this->withToken(tokenDeUsuario(User::factory()->create()))
        ->getJson('/v1/painel/cartoes?mes=2026-12')
        ->assertNotFound()
        ->assertJsonPath('code', 'CARTOES_NAO_ENCONTRADOS');
});

it('bate com o KPI de gastos no cartão do resumo', function (?string $banco) {
    $query = 'mes=2026-12' . ($banco === null ? '' : "&banco={$banco}");

    $gastosCartao = $this->withToken($this->token)->getJson("/v1/painel/resumo?{$query}")->json('data.gastos_cartao');

    $this->withToken($this->token)
        ->getJson("/v1/painel/cartoes?{$query}")
        ->assertJsonPath('data.total_faturas', $gastosCartao);
})->with([null, 'nubank', 'c6']);

it('faz 5 consultas com 1 ou 50 lançamentos', function () {
    $contar = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->withToken($this->token)->getJson('/v1/painel/cartoes?mes=2026-12')->assertOk();

        return collect(DB::getQueryLog())
            ->filter(fn (array $q): bool => (bool) preg_match('/from "(lancamentos|cartoes|cartao_finais)"/', $q['query']))
            ->count();
    };

    $antes  = $contar();
    $nubank = Cartao::query()->findOrFail($this->ids['nubank']);
    Lancamento::factory()->count(50)->noCartao($nubank)->create(['data' => '2026-12-10']);

    expect($antes)->toBe(5)->and($contar())->toBe(5);
});

it('calcula uso e disponível pelo que falta pagar hoje, qualquer que seja o mês', function (string $mes) {
    $this->withToken($this->token)
        ->getJson("/v1/painel/cartoes?mes={$mes}&banco=nubank")
        ->assertOk()
        ->assertJsonPath('data.cartoes.0.em_aberto', 359120)
        ->assertJsonPath('data.cartoes.0.disponivel', 540880)
        ->assertJsonPath('data.cartoes.0.uso_limite', 39.9);
})->with(['2026-12', '2027-01', '2027-03']);

it('libera o limite quando a fatura é paga', function () {
    $c6 = Cartao::query()->findOrFail($this->ids['c6']);
    Lancamento::factory()->pagaFatura($c6, '2026-12')->create(['valor' => 12000, 'data' => '2026-12-18']);

    $this->withToken($this->token)
        ->getJson('/v1/painel/cartoes?mes=2026-12&banco=c6')
        ->assertOk()
        ->assertJsonPath('data.cartoes.0.fatura', 12000)
        ->assertJsonPath('data.cartoes.0.em_aberto', 0)
        ->assertJsonPath('data.cartoes.0.disponivel', 1200000)
        ->assertJsonPath('data.cartoes.0.uso_limite', 0);
});
