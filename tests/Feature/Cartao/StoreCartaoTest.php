<?php

use App\Models\{Banco, Cartao, User};
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-15 12:00:00', 'America/Sao_Paulo'));
    $this->usuario = User::factory()->create();
    $this->nubank  = Banco::factory()->create(['slug' => 'nubank']);
    $this->c6      = Banco::factory()->create(['slug' => 'c6']);
    $this->valido  = [
        'banco'          => 'nubank', 'nome' => 'Nubank Ultravioleta', 'limite' => 900000,
        'dia_fechamento' => 28, 'dia_vencimento' => 6,
    ];
});

it('bloqueia sem autenticação', function () {
    $this->postJson('/v1/cartoes', $this->valido)->assertUnauthorized();
});

it('cria o cartão e responde 201', function () {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson('/v1/cartoes', $this->valido)
        ->assertCreated()
        ->assertJsonPath('data.nome', 'Nubank Ultravioleta')
        ->assertJsonPath('data.banco', 'nubank')
        ->assertJsonPath('data.limite', 900000)
        ->assertJsonPath('data.dia_fechamento', 28)
        ->assertJsonPath('data.dia_vencimento', 6)
        ->assertJsonPath('data.finais', []);

    expect(Cartao::query()->sole())
        ->user_id->toBe($this->usuario->id)
        ->banco_id->toBe($this->nubank->id);
});

it('cria junto com os números', function () {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson('/v1/cartoes', [...$this->valido, 'finais' => [
            ['final' => '5678', 'virtual' => true, 'apelido' => 'Uber'],
            ['final' => '4821'],
        ]])
        ->assertCreated()
        ->assertJsonPath('data.finais.0.final', '4821')
        ->assertJsonPath('data.finais.0.virtual', false)
        ->assertJsonPath('data.finais.1.final', '5678')
        ->assertJsonPath('data.finais.1.virtual', true)
        ->assertJsonPath('data.finais.1.apelido', 'Uber');
});

it('o dono é o usuário do token, mesmo com user_id no corpo', function () {
    $outro = User::factory()->create();

    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson('/v1/cartoes', [...$this->valido, 'user_id' => $outro->id])
        ->assertCreated();

    expect(Cartao::query()->sole()->user_id)->toBe($this->usuario->id);
});

it('aceita limite zero', function () {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson('/v1/cartoes', [...$this->valido, 'limite' => 0])
        ->assertCreated()
        ->assertJsonPath('data.limite', 0);
});

it('aceita o mesmo nome em outro banco', function () {
    Cartao::factory()->for($this->usuario)->for($this->c6)->create(['nome' => 'Nubank Ultravioleta']);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson('/v1/cartoes', $this->valido)
        ->assertCreated();
});

it('aceita o mesmo nome de cartão de outro usuário', function () {
    Cartao::factory()->for($this->nubank)->create(['nome' => 'Nubank Ultravioleta']);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson('/v1/cartoes', $this->valido)
        ->assertCreated();
});

it('recusa dados inválidos com 422 em português', function (array $mudanca, string $campo, ?string $mensagem) {
    Cartao::factory()->for($this->usuario)->for($this->nubank)->create(['nome' => 'Já existe']);

    $resposta = $this->withToken(tokenDeUsuario($this->usuario))
        ->postJson('/v1/cartoes', array_filter([...$this->valido, ...$mudanca], fn ($valor) => $valor !== '__sem__'))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($campo);

    if ($mensagem !== null) {
        expect($resposta->json('errors')[$campo][0])->toBe($mensagem);
    }

    expect(Cartao::query()->count())->toBe(1);
})->with([
    'sem banco'                   => [['banco' => '__sem__'], 'banco', 'O campo banco é obrigatório.'],
    'banco inexistente'           => [['banco' => 'xyz'], 'banco', null],
    'sem nome'                    => [['nome' => '__sem__'], 'nome', 'O campo nome é obrigatório.'],
    'nome longo'                  => [['nome' => str_repeat('a', 61)], 'nome', null],
    'nome repetido no banco'      => [['nome' => 'Já existe'], 'nome', 'Você já tem um cartão com este nome neste banco.'],
    'sem limite'                  => [['limite' => '__sem__'], 'limite', null],
    'limite negativo'             => [['limite' => -1], 'limite', null],
    'limite quebrado'             => [['limite' => 10.5], 'limite', null],
    'fechamento 0'                => [['dia_fechamento' => 0], 'dia_fechamento', null],
    'fechamento 32'               => [['dia_fechamento' => 32], 'dia_fechamento', null],
    'vencimento 32'               => [['dia_vencimento' => 32], 'dia_vencimento', null],
    'vencimento igual fechamento' => [['dia_vencimento' => 28], 'dia_vencimento', 'O dia de vencimento não pode ser igual ao dia de fechamento.'],
    'número com 3 dígitos'        => [['finais' => [['final' => '123']]], 'finais.0.final', 'O número do cartão precisa ter 4 dígitos.'],
    'número com 5 dígitos'        => [['finais' => [['final' => '12345']]], 'finais.0.final', null],
    'número com letra'            => [['finais' => [['final' => '12a4']]], 'finais.0.final', null],
    'número repetido na lista'    => [['finais' => [['final' => '1234'], ['final' => '1234']]], 'finais.1.final', 'Este número está repetido na lista.'],
    'apelido longo'               => [['finais' => [['final' => '1234', 'apelido' => str_repeat('a', 41)]]], 'finais.0.apelido', null],
    'mais de 20 números'          => [['finais' => array_map(fn (int $i): array => ['final' => sprintf('%04d', $i)], range(1, 21))], 'finais', 'Um cartão pode ter até 20 números.'],
]);

it('o cartão novo é aceito no cadastro de lançamentos', function () {
    $token  = tokenDeUsuario($this->usuario);
    $cartao = $this->withToken($token)->postJson('/v1/cartoes', [...$this->valido, 'finais' => [['final' => '4821']]])->json('data');

    $this->withToken($token)
        ->postJson('/v1/lancamentos', [
            'data'     => '2026-12-10', 'descricao' => 'Mercado', 'valor' => 1000,
            'natureza' => 'gasto', 'meio' => 'cartao', 'final' => $cartao['finais'][0]['id'],
        ])
        ->assertCreated()
        ->assertJsonPath('data.cartao.id', $cartao['id'])
        ->assertJsonPath('data.banco', 'nubank');
});
