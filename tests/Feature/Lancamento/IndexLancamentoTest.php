<?php

use App\Models\{Banco, Cartao, Categoria, Lancamento, User};
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-15 12:00:00', 'America/Sao_Paulo'));
    $this->usuario = User::factory()->create();
    $this->nubank  = Banco::factory()->create(['slug' => 'nubank']);
    $this->c6      = Banco::factory()->create(['slug' => 'c6']);
    $this->cartao  = Cartao::factory()->for($this->usuario)->for($this->nubank)->fechaNoDia(28)->create();
    $this->mercado = Categoria::factory()->create(['slug' => 'mercado']);
    $this->criar   = fn (array $dados = []) => Lancamento::factory()->create([
        'user_id' => $this->usuario->id, 'banco_id' => $this->nubank->id, ...$dados,
    ]);
});

it('bloqueia sem autenticação', function () {
    $this->getJson('/v1/lancamentos')->assertUnauthorized();
});

it('lista só os lançamentos do usuário, paginados', function () {
    ($this->criar)(['descricao' => 'Meu']);
    Lancamento::factory()->create(['descricao' => 'De outro']);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson('/v1/lancamentos')
        ->assertOk()
        ->assertJsonPath('data.*.descricao', ['Meu'])
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('meta.per_page', 20);
});

it('responde 200 com lista vazia', function () {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson('/v1/lancamentos')
        ->assertOk()
        ->assertJsonPath('data', []);
});

it('ordena por data, hora (sem hora por último) e id', function () {
    ($this->criar)(['descricao' => 'Dia 9', 'data' => '2026-12-09', 'hora' => '23:00']);
    ($this->criar)(['descricao' => 'Dia 10 sem hora', 'data' => '2026-12-10', 'hora' => null]);
    ($this->criar)(['descricao' => 'Dia 10 às 08h', 'data' => '2026-12-10', 'hora' => '08:00']);
    ($this->criar)(['descricao' => 'Dia 10 às 20h', 'data' => '2026-12-10', 'hora' => '20:00']);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson('/v1/lancamentos')
        ->assertJsonPath('data.*.descricao', ['Dia 10 às 20h', 'Dia 10 às 08h', 'Dia 10 sem hora', 'Dia 9']);
});

it('filtra', function (string $consulta, array $esperados) {
    ($this->criar)(['descricao' => 'Mercado no cartão', 'data' => '2026-12-10', 'meio' => 'cartao', 'cartao_id' => $this->cartao->id, 'categoria_id' => $this->mercado->id]);
    ($this->criar)(['descricao' => 'Compra do dia 28', 'data' => '2026-12-28', 'meio' => 'cartao', 'cartao_id' => $this->cartao->id]);
    ($this->criar)(['descricao' => 'Salário', 'data' => '2026-12-05', 'natureza' => 'receita']);
    ($this->criar)(['descricao' => 'Pix no C6', 'data' => '2026-12-04', 'banco_id' => $this->c6->id]);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson("/v1/lancamentos?{$consulta}")
        ->assertOk()
        ->assertJsonPath('data.*.descricao', $esperados);
})->with([
    'mês pela competência' => ['mes=2027-01', ['Compra do dia 28']],
    'banco'                => ['banco=c6', ['Pix no C6']],
    'natureza'             => ['natureza=receita', ['Salário']],
    'categoria'            => ['categoria=mercado', ['Mercado no cartão']],
    'sem categoria'        => ['categoria=sem', ['Compra do dia 28', 'Salário', 'Pix no C6']],
    'busca'                => ['busca=merc', ['Mercado no cartão']],
    'busca com %'          => ['busca=%25%25', []],
]);

it('filtra pelo cartão do usuário', function () {
    ($this->criar)(['descricao' => 'No cartão', 'meio' => 'cartao', 'cartao_id' => $this->cartao->id]);
    ($this->criar)(['descricao' => 'Fora']);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson("/v1/lancamentos?cartao={$this->cartao->id}")
        ->assertJsonPath('data.*.descricao', ['No cartão']);
});

it('responde 404 para banco ou cartão que não existe ou é de outro', function (string $consulta, string $code) {
    $alheio   = Cartao::factory()->create();
    $consulta = str_replace('ALHEIO', (string) $alheio->id, $consulta);

    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson("/v1/lancamentos?{$consulta}")
        ->assertNotFound()
        ->assertJsonPath('code', $code);
})->with([
    'banco inexistente'  => ['banco=xyz', 'BANCO_NAO_ENCONTRADO'],
    'cartão inexistente' => ['cartao=99999', 'CARTAO_NAO_ENCONTRADO'],
    'cartão de outro'    => ['cartao=ALHEIO', 'CARTAO_NAO_ENCONTRADO'],
]);

it('recusa filtros inválidos com 422', function (string $consulta, string $campo) {
    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson("/v1/lancamentos?{$consulta}")
        ->assertUnprocessable()
        ->assertJsonValidationErrors($campo);
})->with([
    'mês'          => ['mes=2026-13', 'mes'],
    'natureza'     => ['natureza=xyz', 'natureza'],
    'categoria'    => ['categoria=xyz', 'categoria'],
    'busca curta'  => ['busca=a', 'busca'],
    'per_page 101' => ['per_page=101', 'per_page'],
    'banco'        => ['banco=Nu!', 'banco'],
]);

it('pagina', function () {
    foreach ([1, 2, 3] as $dia) {
        ($this->criar)(['descricao' => "Dia {$dia}", 'data' => "2026-12-0{$dia}"]);
    }

    $token = tokenDeUsuario($this->usuario);

    $this->withToken($token)->getJson('/v1/lancamentos?per_page=2')
        ->assertJsonPath('data.*.descricao', ['Dia 3', 'Dia 2'])
        ->assertJsonPath('meta.last_page', 2);

    $this->withToken($token)->getJson('/v1/lancamentos?per_page=2&page=3')
        ->assertJsonPath('data', []);
});

it('não mostra os apagados', function () {
    ($this->criar)(['descricao' => 'Ativo']);
    ($this->criar)(['descricao' => 'Apagado'])->delete();

    $this->withToken(tokenDeUsuario($this->usuario))
        ->getJson('/v1/lancamentos')
        ->assertJsonPath('data.*.descricao', ['Ativo']);
});
