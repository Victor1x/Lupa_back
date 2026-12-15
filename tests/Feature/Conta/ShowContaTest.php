<?php

use App\Models\{Banco, Conta, User};
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->usuario = User::factory()->create();
    Carbon::setTestNow(Carbon::parse('2026-12-15 13:30:00', 'UTC'));
    $this->conta = Conta::factory()->for($this->usuario)->for(Banco::factory()->create(['slug' => 'nubank']))->corrente()->create(['saldo' => -12000]);
});

it('bloqueia sem autenticação', function () {
    $this->getJson("/v1/contas/{$this->conta->id}")->assertUnauthorized();
});

it('mostra a conta, com o nome do tipo e a data no fuso do negócio', function () {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson("/v1/contas/{$this->conta->id}")
        ->assertOk()
        ->assertExactJson(['data' => [
            'id'            => $this->conta->id,
            'banco'         => 'nubank',
            'tipo'          => 'corrente',
            'tipo_nome'     => 'Conta corrente',
            'saldo'         => -12000,
            'atualizado_em' => '2026-12-15T10:30:00-03:00',
            'origem'        => 'manual',
            'conexao_id'    => null,
        ]]);
});

it('responde 404 para conta de outro usuário, apagada ou inexistente', function (string $caso) {
    $id = match ($caso) {
        'de outro usuário' => Conta::factory()->create()->id,
        'apagada'          => tap($this->conta)->delete()->id,
        'inexistente'      => 999999,
    };

    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson("/v1/contas/{$id}")
        ->assertNotFound()
        ->assertJsonPath('code', 'CONTA_NAO_ENCONTRADA');
})->with(['de outro usuário', 'apagada', 'inexistente']);
