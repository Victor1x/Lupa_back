<?php

namespace App\DTOs\Painel;

/**
 * Gastos do mês por categoria, em centavos, do maior valor para o menor.
 * A linha "Sem categoria" vem com slug, cor e ícone nulos.
 */
final readonly class CategoriasData
{
    /**
     * @param list<array{slug: ?string, nome: string, cor: ?string, icone: ?string, valor: int, quantidade: int}> $categorias
     */
    public function __construct(
        public string $mes,
        public ?string $banco,
        public int $total,
        public array $categorias,
    ) {
    }
}
