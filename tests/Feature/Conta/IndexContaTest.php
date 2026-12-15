<?php

use App\Models\{Banco, Conta, User};

beforeEach(function () {
    $this->usuario = User::factory()->create();
    $this->nubank  = Banco::factory()->create(['slug' => 'nubank', 'nome' => 'Nubank']);
    $this->c6      = Banco::factory()->create(['slug' => 'c6', 'nome' => 'C6 Bank']);
});

it('bloqueia sem autenticação', function () {
    $this->getJson('/v1/contas')->assertUnauthorized();
});

it('lista só as contas do usuário, por banco e tipo', function () {
    Conta::factory()->for($this->usuario)->for($this->nubank)->poupanca()->create(['saldo' => 2]);
    Conta::factory()->for($this->usuario)->for($this->nubank)->corrente()->create(['saldo' => 1]);
    Conta::factory()->for($this->usuario)->for($this->c6)->corrente()->create(['saldo' => 3]);
    Conta::factory()->for($this->nubank)->corrente()->create(['saldo' => 99]);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson('/v1/contas')
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('data.*.banco', ['c6', 'nubank', 'nubank'])
        ->assertJsonPath('data.*.tipo', ['corrente', 'corrente', 'poupanca'])
        ->assertJsonPath('data.*.saldo', [3, 1, 2]);
});

it('filtra por banco', function () {
    Conta::factory()->for($this->usuario)->for($this->nubank)->corrente()->create();
    Conta::factory()->for($this->usuario)->for($this->c6)->corrente()->create();

    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson('/v1/contas?banco=c6')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.banco', 'c6');
});

it('responde 404 para banco que não existe', function () {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson('/v1/contas?banco=xyz')
        ->assertNotFound()
        ->assertJsonPath('code', 'BANCO_NAO_ENCONTRADO');
});

it('responde 200 com lista vazia', function () {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson('/v1/contas')
        ->assertOk()
        ->assertExactJson(['data' => []]);
});

it('não lista as contas apagadas', function () {
    Conta::factory()->for($this->usuario)->for($this->nubank)->corrente()->create()->delete();

    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson('/v1/contas')
        ->assertOk()
        ->assertJsonPath('data', []);
});
