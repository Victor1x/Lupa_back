<?php

use App\Models\{Banco, Lancamento, User};
use Database\Seeders\{AdminSeeder, DemoSeeder};
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    config(['auth.admin' => ['name' => 'Admin', 'username' => 'chefe', 'password' => senhaValida()]]);
    $this->seed(AdminSeeder::class);
    $this->seed(DemoSeeder::class);
    $this->admin = User::query()->where('username', 'chefe')->firstOrFail();
    $this->token = tokenDeUsuario($this->admin);
});

it('bloqueia sem autenticação', function () {
    $this->getJson('/v1/painel/gastos-mensais')->assertUnauthorized();
});

it('devolve a série de 12 meses dos gastos', function () {
    $resposta = $this->withToken($this->token)
        ->getJson('/v1/painel/gastos-mensais?filtro=gastos&mes=2026-12')
        ->assertOk()
        ->assertJsonPath('data.filtro', 'gastos')
        ->assertJsonPath('data.ate', '2026-12')
        ->assertJsonPath('data.banco', null)
        ->assertJsonPath('data.bancos', ['c6', 'mercadopago', 'nubank'])
        ->assertJsonCount(12, 'data.meses')
        ->assertJsonPath('data.meses.0.mes', '2026-01')
        ->assertJsonPath('data.meses.11', [
            'mes'       => '2026-12',
            'total'     => 71270,
            'por_banco' => ['c6' => 20750, 'mercadopago' => 6400, 'nubank' => 44120],
        ]);

    foreach (array_slice($resposta->json('data.meses'), 0, 11) as $mes) {
        expect($mes['total'])->toBe(0)
            ->and($mes['por_banco'])->toBe(['c6' => 0, 'mercadopago' => 0, 'nubank' => 0]);
    }
});

it('mostra só os bancos com lançamento do filtro', function () {
    $this->withToken($this->token)
        ->getJson('/v1/painel/gastos-mensais?filtro=cartao&mes=2026-12')
        ->assertOk()
        ->assertJsonPath('data.bancos', ['c6', 'nubank']);
});

it('soma cada filtro como na tabela esperada', function (string $filtro, array $bancos, array $dezembro, int $total) {
    $this->withToken($this->token)
        ->getJson("/v1/painel/gastos-mensais?filtro={$filtro}&mes=2026-12")
        ->assertOk()
        ->assertJsonPath('data.filtro', $filtro)
        ->assertJsonPath('data.bancos', $bancos)
        ->assertJsonPath('data.meses.11.por_banco', $dezembro)
        ->assertJsonPath('data.meses.11.total', $total);
})->with([
    'gastos'         => ['gastos', ['c6', 'mercadopago', 'nubank'], ['c6' => 20750, 'mercadopago' => 6400, 'nubank' => 44120], 71270],
    'cartao'         => ['cartao', ['c6', 'nubank'], ['c6' => 12000, 'nubank' => 44120], 56120],
    'debito'         => ['debito', ['c6', 'mercadopago'], ['c6' => 8750, 'mercadopago' => 6400], 15150],
    'transferencias' => ['transferencias', ['c6', 'nubank'], ['c6' => 20000, 'nubank' => 180000], 200000],
    'guardado'       => ['guardado', ['nubank'], ['nubank' => 150000], 150000],
    'faturas_pagas'  => ['faturas_pagas', ['nubank'], ['nubank' => 60000], 60000],
    'receitas'       => ['receitas', ['nubank'], ['nubank' => 905000], 905000],
]);

it('usa gastos quando o filtro não vem', function () {
    $this->withToken($this->token)
        ->getJson('/v1/painel/gastos-mensais?mes=2026-12')
        ->assertOk()
        ->assertJsonPath('data.filtro', 'gastos');
});

it('termina no mês atual de São Paulo quando o mês não vem', function () {
    Carbon::setTestNow(Carbon::parse('2027-01-01 02:30:00', 'UTC'));

    $this->withToken(tokenDeUsuario($this->admin))
        ->getJson('/v1/painel/gastos-mensais')
        ->assertOk()
        ->assertJsonPath('data.ate', '2026-12')
        ->assertJsonPath('data.meses.11.mes', '2026-12');

    Carbon::setTestNow();
});

it('mostra janeiro quando a série termina em janeiro', function () {
    $this->withToken($this->token)
        ->getJson('/v1/painel/gastos-mensais?mes=2027-01')
        ->assertOk()
        ->assertJsonPath('data.meses.0.mes', '2026-02')
        ->assertJsonPath('data.meses.10.total', 71270)
        ->assertJsonPath('data.meses.11.por_banco.nubank', 15000);
});

it('não mistura lançamentos de outro usuário', function () {
    $outro = User::factory()->create();
    $itau  = Banco::factory()->create(['slug' => 'itau', 'nome' => 'Itaú']);
    Lancamento::factory()->for($outro)->for($itau)->create(['valor' => 99_999_999, 'data' => '2026-12-10']);

    $this->withToken($this->token)
        ->getJson('/v1/painel/gastos-mensais?mes=2026-12')
        ->assertOk()
        ->assertJsonPath('data.bancos', ['c6', 'mercadopago', 'nubank'])
        ->assertJsonPath('data.meses.11.total', 71270);
});

it('filtra a série pelo banco', function () {
    $this->withToken($this->token)
        ->getJson('/v1/painel/gastos-mensais?mes=2026-12&banco=nubank')
        ->assertOk()
        ->assertJsonPath('data.banco', 'nubank')
        ->assertJsonPath('data.bancos', ['nubank'])
        ->assertJsonPath('data.meses.11', ['mes' => '2026-12', 'total' => 44120, 'por_banco' => ['nubank' => 44120]]);
});

it('recusa filtro inválido', function (string $filtro) {
    $this->withToken($this->token)
        ->getJson("/v1/painel/gastos-mensais?filtro={$filtro}")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('filtro');
})->with(['gasto', 'abc']);

it('responde 404 para banco que não existe', function () {
    $this->withToken($this->token)
        ->getJson('/v1/painel/gastos-mensais?banco=xyz')
        ->assertNotFound()
        ->assertJsonPath('code', 'BANCO_NAO_ENCONTRADO');
});

it('responde 404 quando o filtro não tem nada nos 12 meses', function (string $query) {
    $this->withToken($this->token)
        ->getJson("/v1/painel/gastos-mensais?{$query}")
        ->assertNotFound()
        ->assertExactJson(['message' => 'Nenhum lançamento encontrado.', 'code' => 'LANCAMENTOS_NAO_ENCONTRADOS']);
})->with([
    'janela sem lançamentos' => 'mes=2025-06',
    'banco sem o filtro'     => 'filtro=receitas&banco=c6&mes=2026-12',
]);

it('bate com os KPIs do resumo', function () {
    $resumo = $this->withToken($this->token)->getJson('/v1/painel/resumo?mes=2026-12')->json('data');

    $kpiPorFiltro = [
        'gastos'         => $resumo['gastos'],
        'cartao'         => $resumo['gastos_cartao'],
        'debito'         => $resumo['gastos'] - $resumo['gastos_cartao'],
        'transferencias' => $resumo['transferencias'],
        'guardado'       => $resumo['guardado'],
        'faturas_pagas'  => $resumo['faturas_pagas'],
        'receitas'       => $resumo['receitas'],
    ];

    foreach ($kpiPorFiltro as $filtro => $kpi) {
        $this->withToken($this->token)
            ->getJson("/v1/painel/gastos-mensais?filtro={$filtro}&mes=2026-12")
            ->assertJsonPath('data.meses.11.total', $kpi);
    }
});

it('faz uma consulta só com 1 ou 50 lançamentos', function () {
    $contar = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->withToken($this->token)->getJson('/v1/painel/gastos-mensais?mes=2026-12')->assertOk();

        return collect(DB::getQueryLog())
            ->filter(fn (array $q): bool => str_contains($q['query'], '"lancamentos"'))
            ->count();
    };

    $antes = $contar();
    Lancamento::factory()->count(50)->for($this->admin)->create(['data' => '2026-12-10']);

    expect($antes)->toBe(1)->and($contar())->toBe(1);
});
