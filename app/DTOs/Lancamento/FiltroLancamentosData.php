<?php

namespace App\DTOs\Lancamento;

use App\Enums\Natureza;

/** Filtros da lista de lançamentos, já resolvidos (ids no lugar dos slugs). */
final readonly class FiltroLancamentosData
{
    public function __construct(
        public ?string $mes = null,
        public ?int $bancoId = null,
        public ?Natureza $natureza = null,
        public ?int $cartaoId = null,
        public ?string $categoria = null,
        public ?string $busca = null,
        public int $porPagina = 20,
    ) {
    }
}
