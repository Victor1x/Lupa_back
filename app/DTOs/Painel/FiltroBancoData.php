<?php

namespace App\DTOs\Painel;

/**
 * Filtro por banco já resolvido: id para as consultas e slug para a resposta.
 * Os dois nulos significam "todos os bancos".
 */
final readonly class FiltroBancoData
{
    public function __construct(
        public ?int $bancoId = null,
        public ?string $bancoSlug = null,
    ) {
    }
}
