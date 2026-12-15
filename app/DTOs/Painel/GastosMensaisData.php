<?php

namespace App\DTOs\Painel;

use App\Enums\FiltroGrafico;

/**
 * Série de 12 meses do gráfico, em centavos, do mês mais antigo ao mais novo.
 */
final readonly class GastosMensaisData
{
    /**
     * @param list<string>                                                           $bancos
     * @param list<array{mes: string, total: int, por_banco: array<string, int>}> $meses
     */
    public function __construct(
        public FiltroGrafico $filtro,
        public string $ate,
        public ?string $banco,
        public array $bancos,
        public array $meses,
    ) {
    }
}
