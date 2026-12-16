<?php

use App\Enums\StatusConexao;
use App\Models\{Conexao, User};

beforeEach(fn () => $this->usuario = User::factory()->create());

it('bloqueia sem autenticação', function () {
    $this->getJson('/v1/conexoes')->assertUnauthorized();
    $this->getJson('/v1/conexoes/1')->assertUnauthorized();
});

it('lista só as conexões do usuário, pelo nome, sem as desconectadas', function () {
    Conexao::factory()->for($this->usuario)->create(['conector_nome' => 'Nubank']);
    Conexao::factory()->for($this->usuario)->create(['conector_nome' => 'C6 Bank']);
    Conexao::factory()->for($this->usuario)->create(['conector_nome' => 'Apagada'])->delete();
    Conexao::factory()->create(['conector_nome' => 'De outro']);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson('/v1/conexoes')
        ->assertOk()
        ->assertJsonPath('data.*.conector_nome', ['C6 Bank', 'Nubank']);
});

it('sem conexões: 200 com lista vazia', function () {
    $this->withToken(tokenDeUsuario($this->usuario))->getJson('/v1/conexoes')->assertOk()->assertExactJson(['data' => []]);
});

it('mostra uma conexão com o status em português', function () {
    $conexao = Conexao::factory()->for($this->usuario)->comStatus(StatusConexao::ErroDeLogin)->create(['erro' => 'Senha inválida']);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson("/v1/conexoes/{$conexao->id}")
        ->assertOk()
        ->assertJsonPath('data.status', 'LOGIN_ERROR')
        ->assertJsonPath('data.status_nome', 'Erro de login')
        ->assertJsonPath('data.erro', 'Senha inválida');
});

it('diz se a conexão se atualiza sozinha (MeuPluggy)', function () {
    $meuPluggy = Conexao::factory()->for($this->usuario)->create(['conector_id' => 200, 'conector_nome' => 'MeuPluggy']);
    $comum     = Conexao::factory()->for($this->usuario)->create(['conector_nome' => 'Pluggy Bank']);

    $token = tokenDeUsuario($this->usuario);

    $this->withToken($token)->getJson("/v1/conexoes/{$meuPluggy->id}")->assertOk()->assertJsonPath('data.atualiza_sozinha', true);
    $this->withToken($token)->getJson("/v1/conexoes/{$comum->id}")->assertOk()->assertJsonPath('data.atualiza_sozinha', false);
});

it('conexão de outro, desconectada ou inexistente → 404', function (string $caso) {
    $id = match ($caso) {
        'outro'        => Conexao::factory()->create()->id,
        'desconectada' => tap(Conexao::factory()->for($this->usuario)->create())->delete()->id,
        'inexistente'  => 999999,
    };

    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson("/v1/conexoes/{$id}")
        ->assertNotFound()
        ->assertJsonPath('code', 'CONEXAO_NAO_ENCONTRADA');
})->with(['outro', 'desconectada', 'inexistente']);
