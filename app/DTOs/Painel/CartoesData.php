<?php

namespace App\DTOs\Painel;

/**
 * Cartões com compra no mês: fatura do mês, o que falta pagar hoje (em aberto), limite disponível, uso do limite e o gasto de cada número, em centavos.
 *
 * @phpstan-type Numero array{id: int, final: string, virtual: bool, apelido: ?string, categoria: ?array{slug: string, nome: string}, valor: int, percentual_da_fatura: float}
 * Fatia do gráfico: `tipo` é `cartao` (o cartão inteiro), `final` (um número), `outros` (o resto) ou `sem_numero`.
 * @phpstan-type Fatia array{tipo: string, final: ?string, apelido: ?string, virtual: bool, quantidade: int, valor: int}
 * @phpstan-type Card array{id: int, nome: string, banco: string, final_principal: ?string, limite: int, dia_fechamento: int, dia_vencimento: int, fatura: int, em_aberto: int, disponivel: int, uso_limite: float, sem_final: int, sem_final_quantidade: int, aviso: ?string, finais: list<Numero>, fatias: list<Fatia>}
 */
final readonly class CartoesData
{
    /** @param list<Card> $cartoes */
    public function __construct(
        public string $mes,
        public ?string $banco,
        public int $totalFaturas,
        public array $cartoes,
    ) {
    }
}
