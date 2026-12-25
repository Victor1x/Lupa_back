<?php

use App\Models\{Cartao, Lancamento};
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->cartao = Cartao::factory()->fechaNoDia(12)->create();
});

function parcela(Cartao $cartao, string $compra, int $parcela, int $parcelas, string $data): Lancamento
{
    return Lancamento::factory()->noCartao($cartao)->create(['parcelamento' => $compra, 'parcela' => $parcela, 'parcelas' => $parcelas, 'data' => $data, 'valor' => 11326]);
}

it('a parcela no dia do fechamento fica na fatura que fecha quando a seguinte já cai na seguinte', function () {
    $terceira = parcela($this->cartao, 'compra-a', 3, 15, '2027-01-09');
    $segunda  = parcela($this->cartao, 'compra-a', 2, 15, '2026-12-12');

    expect($segunda->fresh()->competencia)->toBe('2026-12')
        ->and($terceira->fresh()->competencia)->toBe('2027-01');
});

it('vale em cadeia e não depende da ordem em que as parcelas são gravadas', function () {
    $segunda  = parcela($this->cartao, 'compra-b', 2, 15, '2026-10-12');
    $terceira = parcela($this->cartao, 'compra-b', 3, 15, '2026-11-12');
    $quarta   = parcela($this->cartao, 'compra-b', 4, 15, '2026-12-12');
    $quinta   = parcela($this->cartao, 'compra-b', 5, 15, '2027-01-09');

    expect([$segunda->fresh()->competencia, $terceira->fresh()->competencia, $quarta->fresh()->competencia, $quinta->fresh()->competencia])
        ->toBe(['2026-10', '2026-11', '2026-12', '2027-01']);
});

it('compra à vista no dia do fechamento continua indo para a fatura seguinte', function () {
    $compra = Lancamento::factory()->noCartao($this->cartao)->create(['data' => '2026-12-12']);

    expect($compra->competencia)->toBe('2027-01');
});

it('parcela no dia do fechamento sem a seguinte na mesma fatura segue a regra da 19', function () {
    $segunda  = parcela($this->cartao, 'compra-c', 2, 3, '2026-12-12');
    $terceira = parcela($this->cartao, 'compra-c', 3, 3, '2027-01-12');

    expect($segunda->fresh()->competencia)->toBe('2027-01')
        ->and($terceira->fresh()->competencia)->toBe('2027-02');
});

it('parcelas fora do dia do fechamento não mudam', function () {
    $cartao = Cartao::factory()->fechaNoDia(29)->create();
    $datas  = ['2026-11-05', '2026-12-05', '2027-01-05'];

    $competencias = collect($datas)->map(fn (string $data, int $i): string => parcela($cartao, 'compra-d', $i + 1, 3, $data)->fresh()->competencia)->all();

    expect($competencias)->toBe(['2026-11', '2026-12', '2027-01']);
});

it('a migration deixa cada compra com no máximo uma parcela por fatura', function () {
    parcela($this->cartao, 'compra-e', 2, 15, '2026-12-12');
    parcela($this->cartao, 'compra-e', 3, 15, '2027-01-09');
    DB::table('lancamentos')->update(['competencia' => '2027-01']);

    (require database_path('migrations/2026_12_24_003619_recalcular_competencia_das_parcelas.php'))->up();

    $porFatura = Lancamento::query()->where('parcelamento', 'compra-e')->get()->countBy('competencia')->all();

    expect($porFatura)->toBe(['2026-12' => 1, '2027-01' => 1]);
});
