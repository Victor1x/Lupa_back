<?php

use App\Models\{Banco, Divida, User};
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-15 12:00:00', 'America/Sao_Paulo'));
    $this->usuario = User::factory()->create();
    $this->c6      = Banco::factory()->create(['slug' => 'c6']);
    $this->divida  = Divida::factory()->for($this->usuario)->doBanco($this->c6)->create([
        'descricao' => 'Empréstimo pessoal', 'total' => 1200000, 'restante' => 700000,
        'parcela'   => 50000, 'parcelas_restantes' => 14, 'dia_vencimento' => 10,
    ]);
});

it('bloqueia sem autenticação', function () {
    $this->patchJson("/v1/dividas/{$this->divida->id}", ['restante' => 1])->assertUnauthorized();
});

it('muda só os campos enviados', function () {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->patchJson("/v1/dividas/{$this->divida->id}", ['restante' => 650000, 'parcelas_restantes' => 13])
        ->assertOk()
        ->assertJsonPath('data.restante', 650000)
        ->assertJsonPath('data.parcelas_restantes', 13)
        ->assertJsonPath('data.descricao', 'Empréstimo pessoal')
        ->assertJsonPath('data.total', 1200000);

    expect($this->divida->fresh())
        ->restante->toBe(650000)
        ->parcelas_restantes->toBe(13)
        ->dia_vencimento->toBe(10);
});

it('troca o banco pelo slug', function () {
    Banco::factory()->create(['slug' => 'nubank']);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->patchJson("/v1/dividas/{$this->divida->id}", ['banco' => 'nubank'])
        ->assertOk()
        ->assertJsonPath('data.banco', 'nubank');
});

it('confere as regras sobre o resultado final', function (array $corpo, string $campo) {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->patchJson("/v1/dividas/{$this->divida->id}", $corpo)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($campo);

    expect($this->divida->fresh()->restante)->toBe(700000);
})->with([
    'zera o restante e deixa as parcelas gravadas' => [['restante' => 0], 'parcelas_restantes'],
    'zera as parcelas e deixa o restante gravado'  => [['parcelas_restantes' => 0], 'parcelas_restantes'],
    'total menor que o restante gravado'           => [['total' => 600000], 'restante'],
    'dia 32'                                       => [['dia_vencimento' => 32], 'dia_vencimento'],
]);

it('quita a dívida e ela sai do quanto devo', function () {
    $token = tokenDeUsuario($this->usuario);

    $this->withToken($token)
        ->patchJson("/v1/dividas/{$this->divida->id}", ['restante' => 0, 'parcelas_restantes' => 0])
        ->assertOk()
        ->assertJsonPath('data.quitada', true)
        ->assertJsonPath('data.percentual_pago', 100);

    $this->withToken($token)->getJson('/v1/painel/quanto-devo')
        ->assertNotFound()
        ->assertJsonPath('code', 'NADA_EM_ABERTO');
});

it('aceita manter a própria descrição', function () {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->patchJson("/v1/dividas/{$this->divida->id}", ['descricao' => 'Empréstimo pessoal'])
        ->assertOk();
});

it('recusa a descrição de outra dívida do usuário', function () {
    Divida::factory()->for($this->usuario)->doBanco($this->c6)->create(['descricao' => 'Financiamento']);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->patchJson("/v1/dividas/{$this->divida->id}", ['descricao' => 'Financiamento'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('descricao');
});

it('com o corpo vazio não muda nada', function () {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->patchJson("/v1/dividas/{$this->divida->id}", [])
        ->assertOk()
        ->assertJsonPath('data.restante', 700000);
});

it('responde 404 para dívida de outro usuário ou apagada, sem mudar nada', function (string $caso) {
    $alvo = match ($caso) {
        'outro usuário' => Divida::factory()->for(User::factory())->doBanco($this->c6)->create(['restante' => 700000]),
        'apagada'       => tap($this->divida)->delete(),
    };

    $this->withToken(tokenDeUsuario($this->usuario))
        ->patchJson("/v1/dividas/{$alvo->id}", ['restante' => 1, 'parcelas_restantes' => 1])
        ->assertNotFound()
        ->assertJsonPath('code', 'DIVIDA_NAO_ENCONTRADA');

    expect(Divida::withTrashed()->findOrFail($alvo->id)->restante)->toBe(700000);
})->with(['outro usuário', 'apagada']);
