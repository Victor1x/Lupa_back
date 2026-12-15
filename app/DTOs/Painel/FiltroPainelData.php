<?php

namespace App\DTOs\Painel;

/**
 * Filtro do painel já resolvido: mês (AAAA-MM) e banco (id para as consultas, slug para a resposta).
 */
final readonly class FiltroPainelData
{
    public function __construct(
        public string $mes,
        public ?int $bancoId = null,
        public ?string $bancoSlug = null,
    ) {
    }
}
