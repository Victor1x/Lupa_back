<?php

use App\Models\{Banco, Cartao, CartaoFinal, Categoria, Lancamento, User};
use App\Services\ParcelamentoService;
use Database\Seeders\{AdminSeeder, DemoSeeder};
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-15 12:00:00', 'America/Sao_Paulo'));
    config(['auth.admin' => ['name' => 'Admin', 'username' => 'chefe', 'password' => senhaValida()]]);
    $this->seed(AdminSeeder::class);
    $this->seed(DemoSeeder::class);
    $this->admin = User::query()->where('username', 'chefe')->firstOrFail();
});

it('lançamento apagado não entra no painel', function (string $rota) {
    $token = tokenDeUsuario($this->admin);
    $antes = $this->withToken($token)->getJson($rota)->assertOk()->json();

    $nubank = Banco::query()->where('slug', 'nubank')->firstOrFail();
    $cartao = Cartao::query()->where('banco_id', $nubank->id)->firstOrFail();
    $final  = CartaoFinal::query()->where('cartao_id', $cartao->id)->firstOrFail();

    $apagados = collect([
        Lancamento::factory()->comFinal($final)->daCategoria(Categoria::query()->firstOrFail())->create(['data' => '2026-12-10', 'valor' => 77700]),
        Lancamento::factory()->receita()->create(['user_id' => $this->admin->id, 'banco_id' => $nubank->id, 'data' => '2026-12-10', 'valor' => 88800]),
        Lancamento::factory()->pagaFatura($cartao, '2026-12')->create(['data' => '2026-12-12', 'valor' => 99900]),
        ...app(ParcelamentoService::class)->parcelar([
            'user_id'   => $this->admin->id, 'banco_id' => $nubank->id, 'cartao_id' => $cartao->id,
            'descricao' => 'Apagado parcelado', 'valor' => 60000, 'data' => '2026-12-10',
        ], 3),
    ]);

    expect($this->withToken($token)->getJson($rota)->json())->not->toBe($antes);

    $apagados->each->delete();

    expect($this->withToken($token)->getJson($rota)->json())->toBe($antes);
})->with([
    'resumo'         => '/v1/painel/resumo?mes=2026-12',
    'gastos mensais' => '/v1/painel/gastos-mensais?filtro=gastos&mes=2026-12',
    'categorias'     => '/v1/painel/categorias?mes=2026-12',
    'cartões'        => '/v1/painel/cartoes?mes=2026-12',
    'quanto devo'    => '/v1/painel/quanto-devo',
]);
