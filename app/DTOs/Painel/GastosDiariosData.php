<?php

namespace App\DTOs\Painel;

use App\Enums\FiltroGrafico;

/**
 * Gráfico de um mês dia a dia, em centavos (20, ampliação). Todos os dias do mês, com zero
 * onde não houve lançamento, e as datas de fora do mês que caíram nele (compra no cartão).
 */
final readonly class GastosDiariosData
{
    /**
     * @param list<string>                                                          $bancos
     * @param list<array{dia: string, total: int, por_banco: array<string, int>}> $dias
     */
    public function __construct(
        public FiltroGrafico $filtro,
        public string $mes,
        public ?string $banco,
        public int $total,
        public array $bancos,
        public array $dias,
    ) {
    }
}
