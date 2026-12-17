<?php

use App\Enums\TipoInvestimento;
use App\Models\{Banco, Investimento, User};

beforeEach(function () {
    $this->usuario = User::factory()->create();
    $this->c6      = Banco::factory()->create(['slug' => 'c6', 'nome' => 'C6 Bank']);
    $this->nubank  = Banco::factory()->create(['slug' => 'nubank', 'nome' => 'Nubank']);
});

function investimento(User $usuario, Banco $banco, array $campos = []): Investimento
{
    return Investimento::factory()->for($usuario)->create(['banco_id' => $banco->id, ...$campos]);
}

it('bloqueia sem autenticação', function () {
    $this->getJson('/v1/investimentos')->assertUnauthorized();
});

it('lista só os do usuário, maior saldo primeiro, com os campos', function () {
    $menor = investimento($this->usuario, $this->c6, ['saldo' => 10000]);
    $maior = investimento($this->usuario, $this->nubank, ['saldo' => 90000, 'nome' => 'Tesouro Selic', 'subtipo' => 'TREASURY']);
    investimento(User::factory()->create(), $this->c6);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson('/v1/investimentos')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $maior->id)
        ->assertJsonPath('data.0.nome', 'Tesouro Selic')
        ->assertJsonPath('data.0.banco', 'nubank')
        ->assertJsonPath('data.0.tipo', 'renda_fixa')
        ->assertJsonPath('data.0.tipo_rotulo', 'Renda fixa')
        ->assertJsonPath('data.0.origem', 'pluggy')
        ->assertJsonPath('data.1.id', $menor->id);
});

it('totais calculados no back, sem os resgatados', function () {
    investimento($this->usuario, $this->c6, ['saldo' => 75000, 'valor_aplicado' => 50000, 'rendimento' => 25000]);
    investimento($this->usuario, $this->nubank, ['tipo' => TipoInvestimento::Acao, 'saldo' => 25000, 'valor_aplicado' => null, 'rendimento' => null]);
    Investimento::factory()->for($this->usuario)->resgatado()->create(['banco_id' => $this->c6->id, 'valor_aplicado' => 999999]);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson('/v1/investimentos?situacao=todas')
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('totais.saldo', 100000)
        ->assertJsonPath('totais.valor_aplicado', 50000)
        ->assertJsonPath('totais.rendimento', 25000)
        ->assertJsonPath('totais.por_tipo', [
            ['tipo' => 'renda_fixa', 'rotulo' => 'Renda fixa', 'saldo' => 75000, 'percentual' => 75],
            ['tipo' => 'acao', 'rotulo' => 'Ações', 'saldo' => 25000, 'percentual' => 25],
        ])
        ->assertJsonPath('totais.por_banco', [
            ['banco' => 'c6', 'nome' => 'C6 Bank', 'saldo' => 75000],
            ['banco' => 'nubank', 'nome' => 'Nubank', 'saldo' => 25000],
        ]);
});

it('resgatados ficam escondidos por padrão', function () {
    investimento($this->usuario, $this->c6);
    Investimento::factory()->for($this->usuario)->resgatado()->create(['banco_id' => $this->c6->id]);

    $this->withToken(tokenDeUsuario($this->usuario))->getJson('/v1/investimentos')->assertJsonCount(1, 'data');
    $this->withToken(tokenDeUsuario($this->usuario))->getJson('/v1/investimentos?situacao=resgatado')
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.situacao', 'resgatado');
});

it('filtra por banco e por tipo', function () {
    investimento($this->usuario, $this->c6);
    investimento($this->usuario, $this->nubank, ['tipo' => TipoInvestimento::Fundo]);

    $this->withToken(tokenDeUsuario($this->usuario))->getJson('/v1/investimentos?banco=nubank')
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.banco', 'nubank');
    $this->withToken(tokenDeUsuario($this->usuario))->getJson('/v1/investimentos?tipo=renda_fixa')
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.banco', 'c6');
});

it('sem investimentos: 200 com lista vazia e totais zerados', function () {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson('/v1/investimentos')
        ->assertOk()
        ->assertExactJson(['data' => [], 'totais' => ['saldo' => 0, 'valor_aplicado' => null, 'rendimento' => null, 'por_tipo' => [], 'por_banco' => []]]);
});

it('banco que não existe → 404', function () {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson('/v1/investimentos?banco=inexistente')
        ->assertNotFound()
        ->assertJsonPath('code', 'BANCO_NAO_ENCONTRADO');
});

it('valida tipo e situação em português', function (string $consulta, string $campo, string $mensagem) {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson("/v1/investimentos?{$consulta}")
        ->assertUnprocessable()
        ->assertJsonPath("errors.{$campo}.0", $mensagem);
})->with([
    'tipo'     => ['tipo=cripto', 'tipo', 'O tipo selecionado é inválido.'],
    'situacao' => ['situacao=vencido', 'situacao', 'O situação selecionado é inválido.'],
]);

it('investimentos não entram nos saldos do painel', function () {
    App\Models\Conta::factory()->for($this->usuario)->create(['banco_id' => $this->c6->id, 'saldo' => 1000]);
    investimento($this->usuario, $this->c6, ['saldo' => 500000]);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson('/v1/painel/saldos')
        ->assertOk()
        ->assertJsonPath('data.total', 1000);
});
