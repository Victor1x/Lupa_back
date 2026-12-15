<?php

use App\Enums\Natureza;

it('considera guardado só entre contas e aplicação', function () {
    $guardadas = array_values(array_filter(Natureza::cases(), fn (Natureza $natureza): bool => $natureza->ehGuardado()));

    expect($guardadas)->toBe([Natureza::EntreContas, Natureza::Aplicacao])
        ->and(Natureza::PagamentoFatura->ehGuardado())->toBeFalse();
});
