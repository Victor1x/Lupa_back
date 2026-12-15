<?php

namespace App\DTOs\Painel;

use App\Enums\TipoConta;

final readonly class SaldosData
{
    /**
     * @param list<array{tipo: TipoConta, valor: int, percentual: float}> $porTipo
     * @param list<array{banco: string, saldo: int}>                      $porBanco
     */
    public function __construct(
        public ?string $banco,
        public int $total,
        public array $porTipo,
        public array $porBanco,
    ) {
    }
}
