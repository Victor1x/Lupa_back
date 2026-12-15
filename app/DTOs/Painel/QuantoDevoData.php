<?php

namespace App\DTOs\Painel;

/**
 * Quanto falta pagar hoje nos cartões: faturas não pagas e parcelamentos, em centavos.
 */
final readonly class QuantoDevoData
{
    /**
     * @param list<array{
     *     id: int,
     *     nome: string,
     *     banco: string,
     *     em_aberto: int,
     *     faturas: list<array{competencia: string, vencimento: string, situacao: string, valor: int, pago: int, restante: int}>,
     *     parcelamentos: list<array{descricao: string, valor_parcela: int, parcelas: int, parcelas_restantes: int, restante: int}>
     * }> $cartoes
     */
    public function __construct(
        public string $hoje,
        public ?string $banco,
        public int $total,
        public int $pagamentosSemFatura,
        public ?string $aviso,
        public array $cartoes,
    ) {
    }
}
