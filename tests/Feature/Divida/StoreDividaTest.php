<?php

use App\Models\{Banco, Divida, User};
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-15 12:00:00', 'America/Sao_Paulo'));
    $this->usuario = User::factory()->create();
    Banco::factory()->create(['slug' => 'c6']);
});

function corpoDivida(array $mudancas = []): array
{
    return [...[
        'banco'              => 'c6',
        'descricao'          => 'Empréstimo pessoal',
        'total'              => 1200000,
        'restante'           => 700000,
        'parcela'            => 50000,
        'parcelas_restantes' => 14,
        'dia_vencimento'     => 10,
    ], ...$mudancas];
}

it('bloqueia sem autenticação', function () {
    $this->postJson('/v1/dividas', corpoDivida())->assertUnauthorized();
    expect(Divida::query()->count())->toBe(0);
});

it('cria a dívida e responde 201', function () {
    $resposta = $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson('/v1/dividas', corpoDivida(['descricao' => '  Empréstimo pessoal  ']))
        ->assertCreated()
        ->assertJsonPath('data.descricao', 'Empréstimo pessoal')
        ->assertJsonPath('data.banco', 'c6')
        ->assertJsonPath('data.proximo_vencimento', '2027-01-10')
        ->assertJsonPath('data.percentual_pago', 41.7)
        ->assertJsonPath('data.quitada', false);

    $divida = Divida::query()->findOrFail($resposta->json('data.id'));
    expect($divida->user_id)->toBe($this->usuario->id)
        ->and($divida->restante)->toBe(700000);
});

it('usa sempre o usuário do token como dono', function () {
    $outro = User::factory()->create();

    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson('/v1/dividas', corpoDivida(['user_id' => $outro->id]))
        ->assertCreated();

    expect(Divida::query()->sole()->user_id)->toBe($this->usuario->id);
});

it('recusa dados inválidos com 422 no campo certo', function (array $mudancas, string $campo) {
    $corpo = corpoDivida($mudancas);
    $corpo = array_filter($corpo, fn ($valor) => $valor !== '__sem__');

    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson('/v1/dividas', $corpo)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($campo);

    expect(Divida::query()->count())->toBe(0);
})->with([
    'sem banco'                    => [['banco' => '__sem__'], 'banco'],
    'banco inexistente'            => [['banco' => 'xyz'], 'banco'],
    'sem descrição'                => [['descricao' => '__sem__'], 'descricao'],
    'descrição longa'              => [['descricao' => str_repeat('a', 81)], 'descricao'],
    'total zero'                   => [['total' => 0], 'total'],
    'total com centavos quebrados' => [['total' => 10.5], 'total'],
    'restante negativo'            => [['restante' => -1], 'restante'],
    'restante maior que o total'   => [['restante' => 1200001], 'restante'],
    'parcela zero'                 => [['parcela' => 0], 'parcela'],
    'parcelas acima de 600'        => [['parcelas_restantes' => 601], 'parcelas_restantes'],
    'dia 0'                        => [['dia_vencimento' => 0], 'dia_vencimento'],
    'dia 32'                       => [['dia_vencimento' => 32], 'dia_vencimento'],
    'restante sem parcelas'        => [['parcelas_restantes' => 0], 'parcelas_restantes'],
    'parcelas sem restante'        => [['restante' => 0], 'parcelas_restantes'],
]);

it('dá as mensagens em português', function () {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson('/v1/dividas', corpoDivida(['dia_vencimento' => 32]))
        ->assertUnprocessable()
        ->assertJsonPath('errors.dia_vencimento.0', 'O campo dia de vencimento não pode ser maior que 31.');
});

it('recusa descrição repetida do mesmo usuário', function () {
    $token = tokenDeUsuario($this->usuario);
    $this->withToken($token)->postJson('/v1/dividas', corpoDivida())->assertCreated();

    $this->withToken($token)->postJson('/v1/dividas', corpoDivida())
        ->assertUnprocessable()
        ->assertJsonPath('errors.descricao.0', 'Você já tem uma dívida com esta descrição.');
});

it('aceita a mesma descrição de outro usuário ou de uma dívida apagada', function () {
    Divida::factory()->for(User::factory())->doBanco(Banco::query()->firstOrFail())->create(['descricao' => 'Empréstimo pessoal']);
    Divida::factory()->for($this->usuario)->doBanco(Banco::query()->firstOrFail())->create(['descricao' => 'Empréstimo pessoal'])->delete();

    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson('/v1/dividas', corpoDivida())
        ->assertCreated();
});

it('aparece no quanto devo', function () {
    $token = tokenDeUsuario($this->usuario);
    $this->withToken($token)->postJson('/v1/dividas', corpoDivida())->assertCreated();

    $this->withToken($token)->getJson('/v1/painel/quanto-devo')
        ->assertOk()
        ->assertJsonPath('data.total_dividas', 700000);
});
