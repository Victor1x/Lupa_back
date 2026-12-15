<?php

use App\Models\{Banco, Conta, User};
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->usuario = User::factory()->create();
    $this->nubank  = Banco::factory()->create(['slug' => 'nubank', 'nome' => 'Nubank']);
    $this->c6      = Banco::factory()->create(['slug' => 'c6', 'nome' => 'C6 Bank']);
});

it('bloqueia sem autenticação', function () {
    $this->getJson('/v1/painel/saldos')->assertUnauthorized();
});

it('devolve total, saldo por tipo e por banco', function () {
    Conta::factory()->for($this->usuario)->for($this->nubank)->corrente()->create(['saldo' => 412390]);
    Conta::factory()->for($this->usuario)->for($this->nubank)->poupanca()->create(['saldo' => 1250000]);
    Conta::factory()->for($this->usuario)->for($this->c6)->corrente()->create(['saldo' => 98712]);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson('/v1/painel/saldos')
        ->assertOk()
        ->assertJsonStructure(['data' => [
            'banco',
            'total',
            'por_tipo'  => [['tipo', 'valor', 'percentual']],
            'por_banco' => [['banco', 'saldo']],
        ]])
        ->assertJsonPath('data.banco', null)
        ->assertJsonPath('data.total', 1761102)
        ->assertJsonPath('data.por_tipo.0.tipo', 'corrente')
        ->assertJsonPath('data.por_tipo.0.valor', 511102)
        ->assertJsonPath('data.por_tipo.1.tipo', 'poupanca')
        ->assertJsonPath('data.por_tipo.1.valor', 1250000)
        ->assertJsonPath('data.por_banco', [
            ['banco' => 'nubank', 'saldo' => 1662390],
            ['banco' => 'c6', 'saldo' => 98712],
        ]);
});

it('não mistura contas de outro usuário', function () {
    Conta::factory()->for($this->usuario)->for($this->nubank)->corrente()->create(['saldo' => 1000]);
    Conta::factory()->for(User::factory())->for($this->c6)->corrente()->create(['saldo' => 99_999_999]);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson('/v1/painel/saldos')
        ->assertOk()
        ->assertJsonPath('data.total', 1000)
        ->assertJsonPath('data.por_banco', [['banco' => 'nubank', 'saldo' => 1000]]);
});

it('filtra todos os blocos pelo banco informado', function () {
    Conta::factory()->for($this->usuario)->for($this->nubank)->corrente()->create(['saldo' => 412390]);
    Conta::factory()->for($this->usuario)->for($this->nubank)->poupanca()->create(['saldo' => 1250000]);
    Conta::factory()->for($this->usuario)->for($this->c6)->corrente()->create(['saldo' => 98712]);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson('/v1/painel/saldos?banco=nubank')
        ->assertOk()
        ->assertJsonPath('data.banco', 'nubank')
        ->assertJsonPath('data.total', 1662390)
        ->assertJsonPath('data.por_tipo.0.valor', 412390)
        ->assertJsonPath('data.por_tipo.0.percentual', 24.8)
        ->assertJsonPath('data.por_tipo.1.percentual', 75.2)
        ->assertJsonPath('data.por_banco', [['banco' => 'nubank', 'saldo' => 1662390]]);
});

it('responde 404 para banco que não existe', function (string $banco) {
    Conta::factory()->for($this->usuario)->for($this->nubank)->create();

    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson("/v1/painel/saldos?banco={$banco}")
        ->assertNotFound()
        ->assertExactJson(['message' => 'Banco não encontrado.', 'code' => 'BANCO_NAO_ENCONTRADO']);
})->with(['nao-existe', 'todos']);

it('responde 422 para banco com formato inválido', function (string $banco) {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson('/v1/painel/saldos?banco=' . urlencode($banco))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('banco');
})->with([
    'com espaço e símbolo' => 'Nu Bank!',
    'maiúsculas'           => 'Nubank',
    'mais de 40 letras'    => str_repeat('a', 41),
]);

it('responde 404 quando o usuário não tem contas', function () {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson('/v1/painel/saldos')
        ->assertNotFound()
        ->assertExactJson(['message' => 'Nenhuma conta encontrada.', 'code' => 'CONTAS_NAO_ENCONTRADAS']);
});

it('responde 404 quando o usuário não tem contas no banco filtrado', function () {
    Conta::factory()->for($this->usuario)->for($this->nubank)->create();

    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson('/v1/painel/saldos?banco=c6')
        ->assertNotFound()
        ->assertJsonPath('code', 'CONTAS_NAO_ENCONTRADAS');
});

it('limita a 120 requisições por minuto por usuário', function () {
    Conta::factory()->for($this->usuario)->for($this->nubank)->create();
    $token = tokenDeUsuario($this->usuario);

    for ($i = 1; $i <= 120; $i++) {
        $this->withToken($token)->getJson('/v1/painel/saldos')->assertOk();
    }

    $this->withToken($token)->getJson('/v1/painel/saldos')->assertTooManyRequests();
});

it('calcula com uma única consulta em contas, mesmo com muitas contas', function () {
    $token  = tokenDeUsuario($this->usuario);
    $bancos = Banco::factory()->count(15)->create();

    foreach ($bancos as $banco) {
        Conta::factory()->for($this->usuario)->for($banco)->corrente()->create();
        Conta::factory()->for($this->usuario)->for($banco)->poupanca()->create();
    }

    DB::flushQueryLog();
    DB::enableQueryLog();

    $this->withToken($token)->getJson('/v1/painel/saldos')->assertOk()->assertJsonCount(15, 'data.por_banco');

    $consultasEmContas = collect(DB::getQueryLog())
        ->filter(fn (array $consulta): bool => str_contains($consulta['query'], '"contas"'));

    expect($consultasEmContas)->toHaveCount(1);
});
