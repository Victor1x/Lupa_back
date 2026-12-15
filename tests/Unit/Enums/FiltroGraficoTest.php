<?php

use App\Enums\{FiltroGrafico, Natureza};

it('define as naturezas de cada filtro', function (FiltroGrafico $filtro, array $esperadas) {
    expect($filtro->naturezas())->toBe($esperadas);
})->with([
    'gastos'         => [FiltroGrafico::Gastos, [Natureza::Gasto]],
    'cartao'         => [FiltroGrafico::Cartao, [Natureza::Gasto]],
    'debito'         => [FiltroGrafico::Debito, [Natureza::Gasto]],
    'transferencias' => [FiltroGrafico::Transferencias, [Natureza::TransferenciaTerceiros]],
    'guardado'       => [FiltroGrafico::Guardado, [Natureza::EntreContas, Natureza::Aplicacao]],
    'faturas pagas'  => [FiltroGrafico::FaturasPagas, [Natureza::PagamentoFatura]],
    'receitas'       => [FiltroGrafico::Receitas, [Natureza::Receita]],
]);

it('usa o ehGuardado da Natureza no filtro guardado', function () {
    $guardadas = array_values(array_filter(Natureza::cases(), fn (Natureza $natureza): bool => $natureza->ehGuardado()));

    expect(FiltroGrafico::Guardado->naturezas())->toBe($guardadas);
});

it('não inclui resgate em nenhum filtro', function () {
    foreach (FiltroGrafico::cases() as $filtro) {
        expect($filtro->naturezas())->not->toContain(Natureza::Resgate);
    }
});
