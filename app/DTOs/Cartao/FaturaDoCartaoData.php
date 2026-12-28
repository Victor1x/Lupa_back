<?php

namespace App\DTOs\Cartao;

use App\Enums\SituacaoFatura;
use App\Models\{Cartao, Lancamento};

/**
 * Uma fatura do cartão com os detalhes (20, ampliação): período, resumo, números e compras.
 *
 * @phpstan-type Resumo array{gastos: int, total_banco: ?int, credito_anterior: int, pagamentos: list<array{data: string, valor: int}>, pago: int, falta_pagar: int}
 * @phpstan-type PorNumero array{id: ?int, final: ?string, apelido: ?string, virtual: bool, valor: int}
 */
final readonly class FaturaDoCartaoData
{
    /**
     * @param Resumo           $resumo
     * @param list<PorNumero>  $porNumero
     * @param list<Lancamento> $lancamentos
     * @param list<string>     $competencias
     */
    public function __construct(
        public Cartao $cartao,
        public ?string $finalPrincipal,
        public string $competencia,
        public SituacaoFatura $situacao,
        public string $inicio,
        public string $fim,
        public string $fechamento,
        public string $vencimento,
        public array $resumo,
        public array $porNumero,
        public ?int $finalFiltrado,
        public array $lancamentos,
        public array $competencias,
    ) {
    }
}
