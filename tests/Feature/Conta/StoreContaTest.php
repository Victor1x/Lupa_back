<?php

use App\Enums\TipoConta;
use App\Models\{Banco, Conta, User};

beforeEach(function () {
    $this->usuario = User::factory()->create();
    $this->nubank  = Banco::factory()->create(['slug' => 'nubank']);
    $this->c6      = Banco::factory()->create(['slug' => 'c6']);
    $this->valido  = ['banco' => 'nubank', 'tipo' => 'corrente', 'saldo' => 412390];
});

it('bloqueia sem autenticação', function () {
    $this->postJson('/v1/contas', $this->valido)->assertUnauthorized();
});

it('cria a conta e responde 201', function () {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson('/v1/contas', $this->valido)
        ->assertCreated()
        ->assertJsonPath('data.banco', 'nubank')
        ->assertJsonPath('data.tipo', 'corrente')
        ->assertJsonPath('data.tipo_nome', 'Conta corrente')
        ->assertJsonPath('data.saldo', 412390);

    expect(Conta::query()->sole())
        ->user_id->toBe($this->usuario->id)
        ->banco_id->toBe($this->nubank->id)
        ->tipo->toBe(TipoConta::Corrente);
});

it('o dono é o usuário do token, mesmo com user_id no corpo', function () {
    $outro = User::factory()->create();

    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson('/v1/contas', [...$this->valido, 'user_id' => $outro->id])
        ->assertCreated();

    expect(Conta::query()->sole()->user_id)->toBe($this->usuario->id);
});

it('aceita saldo negativo e zero', function (int $saldo) {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson('/v1/contas', [...$this->valido, 'saldo' => $saldo])
        ->assertCreated()
        ->assertJsonPath('data.saldo', $saldo);
})->with(['negativo' => -50000, 'zero' => 0, 'no limite' => -1_000_000_000]);

it('aceita o mesmo tipo em outro banco e o outro tipo no mesmo banco', function () {
    Conta::factory()->for($this->usuario)->for($this->c6)->corrente()->create();
    Conta::factory()->for($this->usuario)->for($this->nubank)->poupanca()->create();

    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson('/v1/contas', $this->valido)
        ->assertCreated();
});

it('aceita a mesma conta de outro usuário', function () {
    Conta::factory()->for($this->nubank)->corrente()->create();

    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson('/v1/contas', $this->valido)
        ->assertCreated();
});

it('recria uma conta apagada', function () {
    Conta::factory()->for($this->usuario)->for($this->nubank)->corrente()->create()->delete();

    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson('/v1/contas', $this->valido)
        ->assertCreated();

    expect(Conta::withTrashed()->count())->toBe(2);
});

it('recusa dados inválidos com 422 em português', function (array $mudanca, string $campo, ?string $mensagem) {
    Conta::factory()->for($this->usuario)->for($this->nubank)->poupanca()->create();

    $resposta = $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson('/v1/contas', array_filter([...$this->valido, ...$mudanca], fn ($valor) => $valor !== '__sem__'))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($campo);

    if ($mensagem !== null) {
        $resposta->assertJsonPath("errors.{$campo}.0", $mensagem);
    }

    expect(Conta::query()->count())->toBe(1);
})->with([
    'sem banco'         => [['banco' => '__sem__'], 'banco', 'O campo banco é obrigatório.'],
    'banco inexistente' => [['banco' => 'xyz'], 'banco', null],
    'sem tipo'          => [['tipo' => '__sem__'], 'tipo', 'O campo tipo é obrigatório.'],
    'tipo inválido'     => [['tipo' => 'investimento'], 'tipo', null],
    'sem saldo'         => [['saldo' => '__sem__'], 'saldo', 'O campo saldo é obrigatório.'],
    'saldo quebrado'    => [['saldo' => 10.5], 'saldo', null],
    'saldo acima'       => [['saldo' => 1_000_000_001], 'saldo', null],
    'saldo abaixo'      => [['saldo' => -1_000_000_001], 'saldo', null],
    'poupança repetida' => [['tipo' => 'poupanca'], 'tipo', 'Você já tem uma poupança neste banco.'],
]);

it('recusa conta corrente repetida no banco', function () {
    Conta::factory()->for($this->usuario)->for($this->nubank)->corrente()->create();

    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson('/v1/contas', $this->valido)
        ->assertUnprocessable()
        ->assertJsonPath('errors.tipo.0', 'Você já tem uma conta corrente neste banco.');
});

it('a conta nova aparece no painel de saldos', function () {
    $token = tokenDeUsuario($this->usuario);
    $this->withToken($token)->getJson('/v1/painel/saldos')->assertNotFound();

    $this->withToken($token)->postJson('/v1/contas', $this->valido)->assertCreated();

    $this->withToken($token)->getJson('/v1/painel/saldos')->assertOk()->assertJsonPath('data.total', 412390);
});
