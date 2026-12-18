<?php

namespace App\DTOs\Painel;

/**
 * Resposta de `GET /v1/painel/parcelamentos` (nota 17). Valores em centavos.
 */
final readonly class ParcelamentosData
{
    /**
     * @param array{mes: string, proximo_mes: string, parcelas_do_mes: int, parcelas_do_proximo: int, falta_pagar: int} $totais
     * @param list<array{
     *     id: string,
     *     descricao: string,
     *     categoria: string|null,
     *     banco: string,
     *     cartao: array{id: int, nome: string},
     *     final: array{final: string, apelido: string|null}|null,
     *     data_compra: string,
     *     valor_parcela: int,
     *     valor_total: int,
     *     total_parcelas: int,
     *     pagas: int,
     *     restantes: int,
     *     valor_restante: int,
     *     quitado: bool,
     *     proxima_data: string|null,
     *     proxima_prevista: bool,
     *     ultima_data: string,
     *     parcelas_previstas: int,
     *     parcela_no_mes: array{numero: int, valor: int, situacao: string}|null,
     *     historico: list<array{numero: int, data: string, mes_fatura: string, valor: int, situacao: string, lancamento: int|null}>
     * }> $compras
     */
    public function __construct(
        public ?string $banco,
        public ?string $mes,
        public array $totais,
        public array $compras,
    ) {
    }
}
