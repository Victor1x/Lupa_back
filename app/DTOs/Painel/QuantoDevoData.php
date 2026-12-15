<?php

namespace App\DTOs\Painel;

/**
 * Quanto falta pagar hoje: faturas não pagas e parcelamentos dos cartões, e dívidas com saldo devedor, em centavos.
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
     * @param list<array{
     *     id: int,
     *     descricao: string,
     *     banco: string,
     *     total: int,
     *     restante: int,
     *     parcela: int,
     *     parcelas_restantes: int,
     *     dia_vencimento: int,
     *     proximo_vencimento: string,
     *     percentual_pago: float
     * }> $dividas
     */
    public function __construct(
        public string $hoje,
        public ?string $banco,
        public int $total,
        public int $totalFaturas,
        public int $totalDividas,
        public int $pagamentosSemFatura,
        public ?string $aviso,
        public array $cartoes,
        public array $dividas,
    ) {
    }
}
