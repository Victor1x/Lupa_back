<?php

namespace App\DTOs\Painel;

/**
 * Cartões com compra no mês: fatura, limite disponível, uso do limite e o gasto de cada número, em centavos.
 */
final readonly class CartoesData
{
    /**
     * @param list<array{
     *     id: int,
     *     nome: string,
     *     banco: string,
     *     limite: int,
     *     dia_fechamento: int,
     *     dia_vencimento: int,
     *     fatura: int,
     *     disponivel: int,
     *     uso_limite: float,
     *     sem_final: int,
     *     sem_final_quantidade: int,
     *     aviso: ?string,
     *     finais: list<array{final: string, virtual: bool, apelido: ?string, valor: int}>
     * }> $cartoes
     */
    public function __construct(
        public string $mes,
        public ?string $banco,
        public int $totalFaturas,
        public array $cartoes,
    ) {
    }
}
