<?php

use App\Models\{Banco, Divida, User};
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-15 12:00:00', 'America/Sao_Paulo'));
    $this->usuario = User::factory()->create();
    $this->c6      = Banco::factory()->create(['slug' => 'c6']);
    $this->nubank  = Banco::factory()->create(['slug' => 'nubank']);
});

it('bloqueia sem autenticação', function () {
    $this->getJson('/v1/dividas')->assertUnauthorized();
});

it('lista só as dívidas do usuário com os campos calculados', function () {
    $divida = Divida::factory()->for($this->usuario)->doBanco($this->c6)->create([
        'descricao' => 'Empréstimo pessoal', 'total' => 1200000, 'restante' => 700000,
        'parcela'   => 50000, 'parcelas_restantes' => 14, 'dia_vencimento' => 10,
    ]);
    Divida::factory()->for(User::factory())->doBanco($this->c6)->create();

    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson('/v1/dividas')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0', [
            'id'                 => $divida->id,
            'descricao'          => 'Empréstimo pessoal',
            'banco'              => 'c6',
            'total'              => 1200000,
            'restante'           => 700000,
            'parcela'            => 50000,
            'parcelas_restantes' => 14,
            'dia_vencimento'     => 10,
            'proximo_vencimento' => '2027-01-10',
            'percentual_pago'    => 41.7,
            'quitada'            => false,
            'origem'             => 'manual',
            'conexao_id'         => null,
        ])
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('meta.per_page', 20);
});

it('responde 200 com lista vazia quando o usuário não tem dívidas', function () {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson('/v1/dividas')
        ->assertOk()
        ->assertJsonPath('data', [])
        ->assertJsonPath('meta.total', 0);
});

it('ordena: abertas pelo próximo vencimento, depois as quitadas', function () {
    $criar = fn (string $descricao, int $dia, bool $quitada = false) => Divida::factory()
        ->for($this->usuario)->doBanco($this->c6)
        ->when($quitada, fn ($factory) => $factory->quitada())
        ->create(['descricao' => $descricao, 'dia_vencimento' => $dia]);

    $criar('Z quitada', 1, true);
    $criar('Vence dia 10 (janeiro)', 10);
    $criar('Vence dia 20 (dezembro)', 20);
    $criar('A quitada', 25, true);
    $criar('Vence dia 16 (dezembro)', 16);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson('/v1/dividas')
        ->assertOk()
        ->assertJsonPath('data.*.descricao', [
            'Vence dia 16 (dezembro)',
            'Vence dia 20 (dezembro)',
            'Vence dia 10 (janeiro)',
            'A quitada',
            'Z quitada',
        ]);
});

it('filtra pela situação', function (string $situacao, array $esperadas) {
    Divida::factory()->for($this->usuario)->doBanco($this->c6)->create(['descricao' => 'Aberta']);
    Divida::factory()->for($this->usuario)->doBanco($this->c6)->quitada()->create(['descricao' => 'Quitada']);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson("/v1/dividas?situacao={$situacao}")
        ->assertOk()
        ->assertJsonPath('data.*.descricao', $esperadas);
})->with([
    'abertas'  => ['abertas', ['Aberta']],
    'quitadas' => ['quitadas', ['Quitada']],
    'todas'    => ['todas', ['Aberta', 'Quitada']],
]);

it('filtra pelo banco', function () {
    Divida::factory()->for($this->usuario)->doBanco($this->c6)->create(['descricao' => 'Do C6']);
    Divida::factory()->for($this->usuario)->doBanco($this->nubank)->create(['descricao' => 'Do Nubank']);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson('/v1/dividas?banco=nubank')
        ->assertOk()
        ->assertJsonPath('data.*.descricao', ['Do Nubank']);
});

it('responde 404 para banco que não existe', function () {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson('/v1/dividas?banco=xyz')
        ->assertNotFound()
        ->assertJsonPath('code', 'BANCO_NAO_ENCONTRADO');
});

it('recusa filtros inválidos com 422', function (string $consulta, string $campo) {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson("/v1/dividas?{$consulta}")
        ->assertUnprocessable()
        ->assertJsonValidationErrors($campo);
})->with([
    'situação desconhecida' => ['situacao=xyz', 'situacao'],
    'banco mal formatado'   => ['banco=Nu!', 'banco'],
    'per_page zero'         => ['per_page=0', 'per_page'],
    'per_page acima de 100' => ['per_page=101', 'per_page'],
    'página zero'           => ['page=0', 'page'],
]);

it('pagina a lista', function () {
    foreach (['A', 'B', 'C'] as $letra) {
        Divida::factory()->for($this->usuario)->doBanco($this->c6)->quitada()->create(['descricao' => $letra]);
    }

    $token = tokenDeUsuario($this->usuario);

    $this->withToken($token)->getJson('/v1/dividas?per_page=2')
        ->assertOk()
        ->assertJsonPath('data.*.descricao', ['A', 'B'])
        ->assertJsonPath('meta.last_page', 2);

    $this->withToken($token)->getJson('/v1/dividas?per_page=2&page=2')
        ->assertOk()
        ->assertJsonPath('data.*.descricao', ['C']);

    $this->withToken($token)->getJson('/v1/dividas?per_page=2&page=3')
        ->assertOk()
        ->assertJsonPath('data', []);
});

it('não mostra as dívidas apagadas', function () {
    Divida::factory()->for($this->usuario)->doBanco($this->c6)->create(['descricao' => 'Ativa']);
    Divida::factory()->for($this->usuario)->doBanco($this->c6)->create(['descricao' => 'Apagada'])->delete();

    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson('/v1/dividas')
        ->assertOk()
        ->assertJsonPath('data.*.descricao', ['Ativa']);
});
