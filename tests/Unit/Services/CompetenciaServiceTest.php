<?php

use App\Models\{Cartao, Fatura, Lancamento};
use App\Services\CompetenciaService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

function competencia(string $data, ?int $diaFechamento): string
{
    $cartao = $diaFechamento === null ? null : new Cartao(['dia_fechamento' => $diaFechamento]);

    return app(CompetenciaService::class)->calcular(Carbon::parse($data), $cartao);
}

it('usa o mês da data quando não é cartão', function () {
    expect(competencia('2026-12-30', null))->toBe('2026-12');
});

it('calcula o mês da fatura pelo dia de fechamento', function (string $data, int $fechamento, string $esperado) {
    expect(competencia($data, $fechamento))->toBe($esperado);
})->with([
    'antes do fechamento fica no mês'            => ['2026-12-27', 28, '2026-12'],
    'no dia do fechamento vai para o seguinte'   => ['2026-12-28', 28, '2027-01'],
    'depois do fechamento vai para o seguinte'   => ['2026-11-20', 15, '2026-12'],
    'fechamento 31 em fevereiro fecha no dia 28' => ['2027-02-28', 31, '2027-03'],
    'fevereiro antes do último dia fica no mês'  => ['2027-02-27', 31, '2027-02'],
    'fechamento no dia 1'                        => ['2026-12-01', 1, '2027-01'],
    'janeiro 31 não pula fevereiro'              => ['2027-01-31', 30, '2027-02'],
]);

describe('recálculo ao mudar o fechamento', function () {
    beforeEach(function () {
        Carbon::setTestNow(Carbon::parse('2026-12-20 12:00:00', 'America/Sao_Paulo'));
        $this->cartao = Cartao::factory()->fechaNoDia(28)->create();
    });

    it('move a compra para a fatura certa', function () {
        $compra = Lancamento::factory()->noCartao($this->cartao)->create(['data' => '2026-12-15']);
        expect($compra->competencia)->toBe('2026-12');

        $this->cartao->update(['dia_fechamento' => 10]);
        app(CompetenciaService::class)->recalcularDoCartao($this->cartao);

        expect($compra->fresh()?->competencia)->toBe('2027-01');
    });

    it('recalcula a partir do 1º dia do mês anterior', function () {
        $novembro = Lancamento::factory()->noCartao($this->cartao)->create(['data' => '2026-11-01']);

        $this->cartao->update(['dia_fechamento' => 1]);
        app(CompetenciaService::class)->recalcularDoCartao($this->cartao);

        expect($novembro->fresh()?->competencia)->toBe('2026-12');
    });

    it('não mexe nas compras antigas', function () {
        $outubro = Lancamento::factory()->noCartao($this->cartao)->create(['data' => '2026-10-31']);
        expect($outubro->competencia)->toBe('2026-11');

        $this->cartao->update(['dia_fechamento' => 1]);
        app(CompetenciaService::class)->recalcularDoCartao($this->cartao);

        expect($outubro->fresh()?->competencia)->toBe('2026-11');
    });

    it('não recalcula sozinho ao salvar o cartão (quem recalcula é a Action)', function () {
        $compra = Lancamento::factory()->noCartao($this->cartao)->create(['data' => '2026-12-15']);

        $this->cartao->update(['dia_fechamento' => 10]);

        expect($compra->fresh()?->competencia)->toBe('2026-12');
    });

    it('devolve quantos lançamentos mudaram de mês', function () {
        Lancamento::factory()->noCartao($this->cartao)->create(['data' => '2026-12-15']);
        Lancamento::factory()->noCartao($this->cartao)->create(['data' => '2026-12-05']);

        $this->cartao->update(['dia_fechamento' => 10]);

        expect(app(CompetenciaService::class)->recalcularDoCartao($this->cartao))->toBe(1);
    });

    it('não mexe nas compras de outro cartão', function () {
        $outro  = Cartao::factory()->fechaNoDia(28)->create();
        $compra = Lancamento::factory()->noCartao($outro)->create(['data' => '2026-12-15']);

        $this->cartao->update(['dia_fechamento' => 10]);
        app(CompetenciaService::class)->recalcularDoCartao($this->cartao);

        expect($compra->fresh()?->competencia)->toBe('2026-12');
    });
});

describe('pelas faturas importadas (correção 19)', function () {
    beforeEach(function () {
        // O cadastro diz dia 12; as faturas reais fecharam em 14/10, 14/11 e 12/12.
        $this->cartao = Cartao::factory()->fechaNoDia(12)->create();

        foreach (['2026-10' => '2026-10-14', '2026-11' => '2026-11-14', '2026-12' => '2026-12-12'] as $competencia => $fechamento) {
            Fatura::factory()->create(['cartao_id' => $this->cartao->id, 'competencia' => $competencia, 'fechamento' => $fechamento]);
        }
    });

    it('usa o período da fatura real, e não o dia do cadastro', function (string $data, string $esperado) {
        expect(app(CompetenciaService::class)->calcular(Carbon::parse($data), $this->cartao))->toBe($esperado);
    })->with([
        'entre dois fechamentos reais (cadastro diria dez)' => ['2026-11-13', '2026-11'],
        'no dia do fechamento real vai para a seguinte'     => ['2026-11-14', '2026-12'],
        'dia seguinte ao fechamento'                        => ['2026-11-15', '2026-12'],
        'antes da 1ª fatura, dentro do mês dela'            => ['2026-10-01', '2026-10'],
        'antes do período da 1ª fatura: cadastro'           => ['2026-09-05', '2026-09'],
        'no fechamento da última: seguinte'                 => ['2026-12-12', '2027-01'],
        'depois da última fatura: cadastro'                 => ['2027-01-20', '2027-02'],
    ]);

    it('o mês que o banco prevê fica gravado, mas não define a competência', function () {
        $compra = Lancamento::factory()->noCartao($this->cartao)->create(['data' => '2026-11-13', 'fatura_prevista' => '2026-10']);

        expect($compra->fresh())->competencia->toBe('2026-11')->fatura_prevista->toBe('2026-10');
    });

    it('a migration recalcula as competências já gravadas', function () {
        $compra    = Lancamento::factory()->noCartao($this->cartao)->create(['data' => '2026-11-13']);
        $apagada   = Lancamento::factory()->noCartao($this->cartao)->create(['data' => '2026-11-14']);
        $semCartao = Lancamento::factory()->create(['data' => '2026-11-13']);
        $apagada->delete();
        DB::table('lancamentos')->update(['competencia' => '2020-01']);

        (require database_path('migrations/2026_12_18_020355_recalcular_competencia_do_cartao.php'))->up();

        expect($compra->fresh()->competencia)->toBe('2026-11')
            ->and(Lancamento::withTrashed()->find($apagada->id)->competencia)->toBe('2026-12')
            ->and($semCartao->fresh()->competencia)->toBe('2020-01');
    });
});
