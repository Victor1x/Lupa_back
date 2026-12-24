<?php

namespace App\DTOs\Painel;

use App\Enums\FiltroGrafico;
use App\Models\Lancamento;

/**
 * O que entrou ou saiu num dia do gráfico dia a dia (20, ampliação), com subtotais por grupo.
 */
final readonly class GastosDoDiaData
{
    /**
     * @param list<array{grupo: string, valor: int}> $subtotais
     * @param list<Lancamento>                       $lancamentos
     */
    public function __construct(
        public FiltroGrafico $filtro,
        public string $dia,
        public string $mes,
        public ?string $banco,
        public int $total,
        public array $subtotais,
        public array $lancamentos,
    ) {
    }
}
