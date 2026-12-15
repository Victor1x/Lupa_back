<?php

use App\Models\{Banco, Divida, User};
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-15 12:00:00', 'America/Sao_Paulo'));
    $this->usuario = User::factory()->create();
    $this->divida  = Divida::factory()->for($this->usuario)->doBanco(Banco::factory()->create(['slug' => 'c6']))->create([
        'descricao' => 'Empréstimo pessoal', 'total' => 1200000, 'restante' => 700000,
        'parcela'   => 50000, 'parcelas_restantes' => 14, 'dia_vencimento' => 10,
    ]);
});

it('bloqueia sem autenticação', function () {
    $this->getJson("/v1/dividas/{$this->divida->id}")->assertUnauthorized();
});

it('devolve a dívida', function () {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson("/v1/dividas/{$this->divida->id}")
        ->assertOk()
        ->assertExactJson(['data' => [
            'id'                 => $this->divida->id,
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
        ]]);
});

it('responde 404 para dívida de outro usuário, apagada ou que não existe', function (string $caso) {
    $id = match ($caso) {
        'outro usuário' => Divida::factory()->for(User::factory())->doBanco(Banco::factory()->create())->create()->id,
        'apagada'       => tap($this->divida)->delete()->id,
        'inexistente'   => 999999,
    };

    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson("/v1/dividas/{$id}")
        ->assertNotFound()
        ->assertExactJson(['message' => 'Dívida não encontrada.', 'code' => 'DIVIDA_NAO_ENCONTRADA']);
})->with(['outro usuário', 'apagada', 'inexistente']);
