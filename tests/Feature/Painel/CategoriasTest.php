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
    $this->token = tokenDeUsuario($this->admin);
});

it('bloqueia sem autenticação', function () {
    $this->getJson('/v1/painel/categorias')
        ->assertUnauthorized()
        ->assertExactJson(['message' => 'Não autenticado.']);
});

it('devolve os gastos do mês por categoria', function () {
    $this->withToken($this->token)
        ->getJson('/v1/painel/categorias?mes=2026-12')
        ->assertOk()
        ->assertExactJson(['data' => [
            'mes'        => '2026-12',
            'banco'      => null,
            'total'      => 71270,
            'categorias' => [
                ['slug' => 'mercado',      'nome' => 'Mercado',      'cor' => '#16a34a', 'icone' => '🛒', 'valor' => 51630, 'quantidade' => 2],
                ['slug' => 'restaurantes', 'nome' => 'Restaurantes', 'cor' => '#ea580c', 'icone' => '🍽️', 'valor' => 12000, 'quantidade' => 1],
                ['slug' => 'saude',        'nome' => 'Saúde',        'cor' => '#dc2626', 'icone' => '💊', 'valor' => 8750,  'quantidade' => 1],
                ['slug' => 'transporte',   'nome' => 'Transporte',   'cor' => '#2563eb', 'icone' => '🚗', 'valor' => 3890,  'quantidade' => 1],
                ['slug' => 'compras',      'nome' => 'Compras',      'cor' => '#9333ea', 'icone' => '🛍️', 'valor' => -5000, 'quantidade' => 1],
            ],
        ]]);
});

it('filtra pelo banco', function () {
    $resposta = $this->withToken($this->token)
        ->getJson('/v1/painel/categorias?mes=2026-12&banco=nubank')
        ->assertOk()
        ->assertJsonPath('data.banco', 'nubank')
        ->assertJsonPath('data.total', 44120);

    expect(array_column($resposta->json('data.categorias'), 'valor', 'slug'))
        ->toBe(['mercado' => 45230, 'transporte' => 3890, 'compras' => -5000]);
});

it('usa a competência: a compra do dia do fechamento conta no mês seguinte', function () {
    $this->withToken($this->token)
        ->getJson('/v1/painel/categorias?mes=2027-01')
        ->assertOk()
        ->assertJsonPath('data.total', 15000)
        ->assertJsonCount(1, 'data.categorias')
        ->assertJsonPath('data.categorias.0.slug', 'compras');
});

it('usa o mês atual de São Paulo quando o mês não vem', function () {
    Carbon::setTestNow(Carbon::parse('2027-01-01 02:30:00', 'UTC'));

    $this->withToken(tokenDeUsuario($this->admin))
        ->getJson('/v1/painel/categorias')
        ->assertOk()
        ->assertJsonPath('data.mes', '2026-12');
});

it('não mistura os lançamentos de outro usuário', function () {
    $outro = User::factory()->create();
    Lancamento::factory()->for($outro)->create(['data' => '2026-12-10', 'valor' => 99999]);

    $this->withToken($this->token)
        ->getJson('/v1/painel/categorias?mes=2026-12')
        ->assertOk()
        ->assertJsonPath('data.total', 71270);
});

it('valida o mês', function () {
    $this->withToken($this->token)
        ->getJson('/v1/painel/categorias?mes=2026-13')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('mes');
});

it('responde 404 para banco que não existe', function () {
    $this->withToken($this->token)
        ->getJson('/v1/painel/categorias?banco=xyz')
        ->assertNotFound()
        ->assertJsonPath('code', 'BANCO_NAO_ENCONTRADO');
});

it('responde 404 quando não há gastos no mês', function (string $query) {
    $this->withToken($this->token)
        ->getJson("/v1/painel/categorias?{$query}")
        ->assertNotFound()
        ->assertExactJson(['message' => 'Nenhum lançamento encontrado.', 'code' => 'LANCAMENTOS_NAO_ENCONTRADOS']);
})->with([
    'mês sem gastos'   => 'mes=2026-11',
    'banco sem gastos' => 'mes=2027-01&banco=c6',
]);

it('bate com o KPI de gastos do resumo', function (?string $banco) {
    $query = 'mes=2026-12' . ($banco === null ? '' : "&banco={$banco}");

    $gastos = $this->withToken($this->token)->getJson("/v1/painel/resumo?{$query}")->json('data.gastos');

    $this->withToken($this->token)
        ->getJson("/v1/painel/categorias?{$query}")
        ->assertJsonPath('data.total', $gastos);
})->with([null, 'nubank', 'c6', 'mercadopago']);

it('faz uma consulta só com 1 ou 50 lançamentos', function () {
    $contar = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->withToken($this->token)->getJson('/v1/painel/categorias?mes=2026-12')->assertOk();

        return collect(DB::getQueryLog())
            ->filter(fn (array $q): bool => str_contains($q['query'], '"lancamentos"'))
            ->count();
    };

    $antes = $contar();
    Lancamento::factory()->count(50)->for($this->admin)->create(['data' => '2026-12-10']);

    expect($antes)->toBe(1)->and($contar())->toBe(1);
});
