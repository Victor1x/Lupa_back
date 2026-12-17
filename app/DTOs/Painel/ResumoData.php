<?php

namespace App\DTOs\Painel;

/**
 * KPIs do mês, em centavos.
 */
final readonly class ResumoData
{
    public function __construct(
        public string $mes,
        public ?string $banco,
        public int $gastos,
        public int $gastosCartao,
        public int $gastosForaCartao,
        public int $transferencias,
        public int $qtdTransferencias,
        public int $guardado,
        public int $faturasPagas,
        public int $receitas,
        public int $saldoTotal,
    ) {
    }
}
