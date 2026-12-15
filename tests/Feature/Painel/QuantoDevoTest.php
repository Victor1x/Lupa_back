<?php

use App\Models\{Banco, Cartao, Divida, Lancamento, User};
use Database\Seeders\{AdminSeeder, DemoSeeder};
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Fixa "hoje" (horário de São Paulo) antes de criar o token, que vale 5 horas. */
function hojeEm(string $dataHora): void
{
    Carbon::setTestNow(Carbon::parse($dataHora, 'America/Sao_Paulo'));
}

beforeEach(function () {
    hojeEm('2026-12-15 12:00:00');
    config(['auth.admin' => ['name' => 'Admin', 'username' => 'chefe', 'password' => senhaValida()]]);
    $this->seed(AdminSeeder::class);
    $this->seed(DemoSeeder::class);
    $this->admin = User::query()->where('username', 'chefe')->firstOrFail();
    $this->ids   = Cartao::query()->join('bancos', 'bancos.id', '=', 'cartoes.banco_id')->pluck('cartoes.id', 'bancos.slug');
});

it('bloqueia sem autenticação', function () {
    $this->getJson('/v1/painel/quanto-devo')
        ->assertUnauthorized()
        ->assertExactJson(['message' => 'Não autenticado.']);
});

it('devolve as faturas não pagas e as parcelas de hoje', function () {
    $this->withToken(tokenDeUsuario($this->admin))
        ->getJson('/v1/painel/quanto-devo')
        ->assertOk()
        ->assertExactJson(['data' => [
            'hoje'                  => '2026-12-15',
            'banco'                 => null,
            'total'                 => 1071120,
            'total_faturas'         => 371120,
            'total_dividas'         => 700000,
            'pagamentos_sem_fatura' => 0,
            'aviso'                 => null,
            'cartoes'               => [
                [
                    'id'      => $this->ids['c6'], 'nome' => 'C6 Carbon', 'banco' => 'c6', 'em_aberto' => 12000,
                    'faturas' => [
                        ['competencia' => '2026-12', 'vencimento' => '2026-12-20', 'situacao' => 'fechada', 'valor' => 12000, 'pago' => 0, 'restante' => 12000, 'origem' => 'calculada'],
                    ],
                    'parcelamentos' => [],
                ],
                [
                    'id'      => $this->ids['nubank'], 'nome' => 'Nubank Ultravioleta', 'banco' => 'nubank', 'em_aberto' => 359120,
                    'faturas' => [
                        ['competencia' => '2026-12', 'vencimento' => '2027-01-06', 'situacao' => 'aberta', 'valor' => 44120, 'pago' => 0, 'restante' => 44120, 'origem' => 'calculada'],
                        ['competencia' => '2027-01', 'vencimento' => '2027-02-06', 'situacao' => 'futura', 'valor' => 15000, 'pago' => 0, 'restante' => 15000, 'origem' => 'calculada'],
                        ['competencia' => '2027-02', 'vencimento' => '2027-03-06', 'situacao' => 'futura', 'valor' => 100000, 'pago' => 0, 'restante' => 100000, 'origem' => 'calculada'],
                        ['competencia' => '2027-03', 'vencimento' => '2027-04-06', 'situacao' => 'futura', 'valor' => 100000, 'pago' => 0, 'restante' => 100000, 'origem' => 'calculada'],
                        ['competencia' => '2027-04', 'vencimento' => '2027-05-06', 'situacao' => 'futura', 'valor' => 100000, 'pago' => 0, 'restante' => 100000, 'origem' => 'calculada'],
                    ],
                    'parcelamentos' => [
                        ['descricao' => 'Notebook', 'valor_parcela' => 100000, 'parcelas' => 3, 'parcelas_restantes' => 3, 'restante' => 300000],
                    ],
                ],
            ],
            'dividas' => [
                [
                    'id'             => Divida::query()->where('descricao', 'Empréstimo pessoal')->value('id'),
                    'descricao'      => 'Empréstimo pessoal', 'banco' => 'c6',
                    'total'          => 1200000, 'restante' => 700000, 'parcela' => 50000, 'parcelas_restantes' => 14,
                    'dia_vencimento' => 10, 'proximo_vencimento' => '2027-01-10', 'percentual_pago' => 41.7,
                ],
            ],
        ]]);
});

it('filtra pelo banco', function () {
    $this->withToken(tokenDeUsuario($this->admin))
        ->getJson('/v1/painel/quanto-devo?banco=nubank')
        ->assertOk()
        ->assertJsonPath('data.banco', 'nubank')
        ->assertJsonPath('data.total', 359120)
        ->assertJsonPath('data.total_dividas', 0)
        ->assertJsonPath('data.dividas', [])
        ->assertJsonCount(1, 'data.cartoes')
        ->assertJsonPath('data.cartoes.0.nome', 'Nubank Ultravioleta');
});

it('soma a fatura e a dívida do banco filtrado', function () {
    $this->withToken(tokenDeUsuario($this->admin))
        ->getJson('/v1/painel/quanto-devo?banco=c6')
        ->assertOk()
        ->assertJsonPath('data.total_faturas', 12000)
        ->assertJsonPath('data.total_dividas', 700000)
        ->assertJsonPath('data.total', 712000);
});

it('responde 200 com cartões vazios quando só há dívida', function () {
    $usuario = User::factory()->create();
    Divida::factory()->for($usuario)->doBanco(Banco::factory()->create(['slug' => 'inter']))->create(['restante' => 300000, 'total' => 400000]);

    $this->withToken(tokenDeUsuario($usuario))
        ->getJson('/v1/painel/quanto-devo')
        ->assertOk()
        ->assertJsonPath('data.cartoes', [])
        ->assertJsonPath('data.total_faturas', 0)
        ->assertJsonPath('data.total', 300000)
        ->assertJsonPath('data.dividas.0.banco', 'inter');
});

it('responde 404 quando não há nada a pagar', function (?string $banco, bool $outroUsuario) {
    $usuario = $outroUsuario ? User::factory()->create() : $this->admin;

    $this->withToken(tokenDeUsuario($usuario))
        ->getJson('/v1/painel/quanto-devo' . ($banco === null ? '' : "?banco={$banco}"))
        ->assertNotFound()
        ->assertExactJson(['message' => 'Nada em aberto.', 'code' => 'NADA_EM_ABERTO']);
})->with([
    'banco sem nada a pagar' => ['mercadopago', false],
    'usuário sem nada'       => [null, true],
]);

it('mostra a fatura vencida sem pagamento como atrasada', function () {
    hojeEm('2026-12-21 12:00:00');

    $this->withToken(tokenDeUsuario($this->admin))
        ->getJson('/v1/painel/quanto-devo?banco=c6')
        ->assertOk()
        ->assertJsonPath('data.cartoes.0.faturas.0.situacao', 'atrasada')
        ->assertJsonPath('data.total_faturas', 12000);
});

it('desconta o pagamento parcial e tira a fatura paga', function (int $pago, ?int $restante) {
    hojeEm('2026-12-21 12:00:00');
    $c6 = Cartao::query()->findOrFail($this->ids['c6']);
    Lancamento::factory()->pagaFatura($c6, '2026-12')->create(['valor' => $pago, 'data' => '2026-12-21']);

    $resposta = $this->withToken(tokenDeUsuario($this->admin))->getJson('/v1/painel/quanto-devo');

    $c6Na = collect($resposta->json('data.cartoes'))->firstWhere('banco', 'c6');

    expect($c6Na === null ? null : $c6Na['faturas'][0]['restante'])->toBe($restante);

    if ($restante !== null) {
        expect($c6Na['faturas'][0]['pago'])->toBe($pago);
    }
})->with([
    'parcial' => [5000, 7000],
    'total'   => [12000, null],
    'a mais'  => [20000, null],
]);

it('fecha a fatura no dia do fechamento', function () {
    hojeEm('2026-12-30 12:00:00');

    $this->withToken(tokenDeUsuario($this->admin))
        ->getJson('/v1/painel/quanto-devo?banco=nubank')
        ->assertOk()
        ->assertJsonPath('data.cartoes.0.faturas.0.situacao', 'fechada')
        ->assertJsonPath('data.cartoes.0.faturas.1.situacao', 'aberta');
});

it('usa o dia de São Paulo, não o de UTC', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-21 01:00:00', 'UTC'));

    $this->withToken(tokenDeUsuario($this->admin))
        ->getJson('/v1/painel/quanto-devo?banco=c6')
        ->assertOk()
        ->assertJsonPath('data.hoje', '2026-12-20')
        ->assertJsonPath('data.cartoes.0.faturas.0.situacao', 'fechada');
});

it('avisa sobre pagamento de fatura sem a fatura indicada', function () {
    Lancamento::factory()->pagamentoFatura()->for($this->admin)
        ->create(['banco_id' => Cartao::query()->findOrFail($this->ids['c6'])->banco_id, 'data' => '2026-12-10']);

    $this->withToken(tokenDeUsuario($this->admin))
        ->getJson('/v1/painel/quanto-devo')
        ->assertOk()
        ->assertJsonPath('data.pagamentos_sem_fatura', 1)
        ->assertJsonPath('data.aviso', '1 pagamento de fatura sem a fatura indicada');
});

it('não mistura os dados de outro usuário', function () {
    $outro  = User::factory()->create();
    $cartao = Cartao::factory()->fechaNoDia(28)->for($outro)->create();
    Lancamento::factory()->noCartao($cartao)->create(['valor' => 999999, 'data' => '2026-12-10']);
    Lancamento::factory()->pagamentoFatura()->for($outro)->create(['data' => '2026-12-10']);
    Divida::factory()->for($outro)->create();

    $this->withToken(tokenDeUsuario($this->admin))
        ->getJson('/v1/painel/quanto-devo')
        ->assertOk()
        ->assertJsonPath('data.total', 1071120)
        ->assertJsonCount(1, 'data.dividas')
        ->assertJsonPath('data.pagamentos_sem_fatura', 0)
        ->assertJsonCount(2, 'data.cartoes');
});

it('valida o banco', function (string $banco, int $status) {
    $this->withToken(tokenDeUsuario($this->admin))
        ->getJson("/v1/painel/quanto-devo?banco={$banco}")
        ->assertStatus($status);
})->with([
    'banco que não existe' => ['xyz', 404],
    'formato inválido'     => ['Nu!', 422],
]);

it('faz 6 consultas com 1 ou 50 lançamentos e dívidas', function () {
    $token  = tokenDeUsuario($this->admin);
    $contar = function () use ($token): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->withToken($token)->getJson('/v1/painel/quanto-devo')->assertOk();

        return collect(DB::getQueryLog())
            ->filter(fn (array $q): bool => (bool) preg_match('/from "(lancamentos|cartoes|dividas)"/', $q['query']))
            ->count();
    };

    $antes  = $contar();
    $nubank = Cartao::query()->findOrFail($this->ids['nubank']);
    Lancamento::factory()->count(50)->noCartao($nubank)->create(['data' => '2026-12-10']);
    Divida::factory()->count(50)->for($this->admin)->doBanco(Banco::query()->where('slug', 'c6')->firstOrFail())->create();

    expect($antes)->toBe(6)->and($contar())->toBe(6);
});
