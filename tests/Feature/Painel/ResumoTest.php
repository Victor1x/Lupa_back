<?php

use App\Models\{Lancamento, User};
use Database\Seeders\{AdminSeeder, DemoSeeder};
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    config(['auth.admin' => ['name' => 'Admin', 'username' => 'chefe', 'password' => senhaValida()]]);
    $this->seed(AdminSeeder::class);
    $this->seed(DemoSeeder::class);
    $this->admin = User::query()->where('username', 'chefe')->firstOrFail();
});

it('bloqueia sem autenticação', function () {
    $this->getJson('/v1/painel/resumo')->assertUnauthorized();
});

it('devolve os KPIs do mês com os dados de demonstração', function () {
    $this->withToken(tokenDeUsuario($this->admin))
        ->getJson('/v1/painel/resumo?mes=2026-12')
        ->assertOk()
        ->assertExactJson(['data' => [
            'mes'                => '2026-12',
            'banco'              => null,
            'gastos'             => 71270,
            'gastos_cartao'      => 56120,
            'gastos_fora_cartao' => 15150,
            'transferencias'     => 200000,
            'qtd_transferencias' => 2,
            'guardado'           => 150000,
            'faturas_pagas'      => 60000,
            'receitas'           => 905000,
            'saldo_total'        => 2094557,
        ]]);
});

it('não mistura lançamentos de outro usuário', function () {
    $outro = User::factory()->create();
    Lancamento::factory()->for($outro)->create(['valor' => 99_999_999, 'data' => '2026-12-10']);

    $this->withToken(tokenDeUsuario($this->admin))
        ->getJson('/v1/painel/resumo?mes=2026-12')
        ->assertOk()
        ->assertJsonPath('data.gastos', 71270);
});

it('filtra todos os KPIs pelo banco', function () {
    $this->withToken(tokenDeUsuario($this->admin))
        ->getJson('/v1/painel/resumo?mes=2026-12&banco=nubank')
        ->assertOk()
        ->assertJsonPath('data.banco', 'nubank')
        ->assertJsonPath('data.gastos', 44120)
        ->assertJsonPath('data.gastos_cartao', 44120)
        ->assertJsonPath('data.gastos_fora_cartao', 0)
        ->assertJsonPath('data.transferencias', 180000)
        ->assertJsonPath('data.qtd_transferencias', 1)
        ->assertJsonPath('data.guardado', 150000)
        ->assertJsonPath('data.faturas_pagas', 60000)
        ->assertJsonPath('data.receitas', 905000)
        ->assertJsonPath('data.saldo_total', 1662390);
});

it('soma em gastos_fora_cartao os gastos de todo meio que não é o cartão', function () {
    $usuario = User::factory()->create();
    $banco   = \App\Models\Banco::query()->where('slug', 'c6')->firstOrFail();
    $gasto   = fn (string $meio, int $valor) => Lancamento::factory()->for($usuario)->create([
        'banco_id' => $banco->id, 'cartao_id' => null, 'natureza' => 'gasto', 'meio' => $meio, 'valor' => $valor, 'data' => '2026-11-10',
    ]);

    $gasto('debito', 1000);
    $gasto('pix', 2000);
    $gasto('boleto', 3000);
    $gasto('outro', -500); // estorno (sozinho no seu meio) abate
    Lancamento::factory()->for($usuario)->create(['banco_id' => $banco->id, 'natureza' => 'receita', 'meio' => 'pix', 'valor' => 9000, 'data' => '2026-11-10']);

    $resumo = $this->withToken(tokenDeUsuario($usuario))->getJson('/v1/painel/resumo?mes=2026-11')->assertOk()->json('data');

    expect($resumo['gastos_fora_cartao'])->toBe(5500)
        ->and($resumo['gastos_cartao'])->toBe(0)
        ->and($resumo['gastos'])->toBe($resumo['gastos_cartao'] + $resumo['gastos_fora_cartao']);
});

it('usa o mês atual no fuso de São Paulo quando o mês não vem', function () {
    Carbon::setTestNow(Carbon::parse('2027-01-01 02:30:00', 'UTC'));

    $this->withToken(tokenDeUsuario($this->admin))
        ->getJson('/v1/painel/resumo')
        ->assertOk()
        ->assertJsonPath('data.mes', '2026-12');

    Carbon::setTestNow();
});

it('recusa mês com formato inválido', function (string $mes) {
    $this->withToken(tokenDeUsuario($this->admin))
        ->getJson("/v1/painel/resumo?mes={$mes}")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('mes');
})->with(['2026-13', '12-2026', 'abc']);

it('responde 404 para banco que não existe', function () {
    $this->withToken(tokenDeUsuario($this->admin))
        ->getJson('/v1/painel/resumo?mes=2026-12&banco=xyz')
        ->assertNotFound()
        ->assertJsonPath('code', 'BANCO_NAO_ENCONTRADO');
});

it('responde 404 para mês sem lançamentos', function () {
    $this->withToken(tokenDeUsuario($this->admin))
        ->getJson('/v1/painel/resumo?mes=2027-06')
        ->assertNotFound()
        ->assertExactJson(['message' => 'Nenhum lançamento encontrado.', 'code' => 'LANCAMENTOS_NAO_ENCONTRADOS']);
});

it('responde 404 quando o banco filtrado não tem lançamentos no mês', function () {
    $this->withToken(tokenDeUsuario($this->admin))
        ->getJson('/v1/painel/resumo?mes=2027-01&banco=c6')
        ->assertNotFound()
        ->assertJsonPath('code', 'LANCAMENTOS_NAO_ENCONTRADOS');
});

it('faz o mesmo número de consultas com 1 ou 50 lançamentos', function () {
    $token = tokenDeUsuario($this->admin);

    $contar = function () use ($token): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->withToken($token)->getJson('/v1/painel/resumo?mes=2026-12')->assertOk();

        return collect(DB::getQueryLog())
            ->filter(fn (array $q): bool => str_contains($q['query'], '"lancamentos"') || str_contains($q['query'], '"contas"'))
            ->count();
    };

    $antes = $contar();
    Lancamento::factory()->count(50)->for($this->admin)->create(['data' => '2026-12-10']);

    expect($antes)->toBe(2)->and($contar())->toBe(2);
});
