<?php

namespace App\Enums;

use App\Models\Lancamento;
use Illuminate\Database\Eloquent\Builder;

/**
 * O que o gráfico mensal do painel soma. Fonte da verdade dos filtros
 * (antes no calculos.ts do front). Resgate não entra em nenhum.
 */
enum FiltroGrafico: string
{
    case Gastos         = 'gastos';
    case Cartao         = 'cartao';
    case Debito         = 'debito';
    case Transferencias = 'transferencias';
    case Guardado       = 'guardado';
    case FaturasPagas   = 'faturas_pagas';
    case Receitas       = 'receitas';

    /** @return list<Natureza> naturezas que entram neste filtro */
    public function naturezas(): array
    {
        return match ($this) {
            self::Gastos, self::Cartao, self::Debito => [Natureza::Gasto],
            self::Transferencias                     => [Natureza::TransferenciaTerceiros],
            self::Guardado                           => array_values(array_filter(
                Natureza::cases(),
                fn (Natureza $natureza): bool => $natureza->ehGuardado(),
            )),
            self::FaturasPagas => [Natureza::PagamentoFatura],
            self::Receitas     => [Natureza::Receita],
        };
    }

    /**
     * Acrescenta à consulta o WHERE de natureza (e de meio, em cartão/débito).
     *
     * @param Builder<Lancamento> $query
     */
    public function aplicar(Builder $query): void
    {
        $query->whereIn(
            'lancamentos.natureza',
            array_map(fn (Natureza $natureza): string => $natureza->value, $this->naturezas()),
        );

        if ($this === self::Cartao) {
            $query->where('lancamentos.meio', Meio::Cartao->value);
        }

        if ($this === self::Debito) {
            $query->where('lancamentos.meio', '<>', Meio::Cartao->value);
        }
    }
}
