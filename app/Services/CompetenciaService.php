<?php

namespace App\Services;

use App\Models\{Cartao, Lancamento};
use Carbon\{CarbonImmutable, CarbonInterface};

/**
 * Mês (AAAA-MM) em que um lançamento conta.
 * Cartão: mês em que a fatura fecha (no dia do fechamento ou depois → fatura seguinte).
 * Sem cartão: o mês da própria data.
 */
final class CompetenciaService
{
    public function calcular(CarbonInterface $data, ?Cartao $cartao): string
    {
        if ($cartao === null) {
            return $data->format('Y-m');
        }

        $fechamento = min($cartao->dia_fechamento, $data->daysInMonth);

        return $data->day >= $fechamento
            ? $data->copy()->startOfMonth()->addMonth()->format('Y-m')
            : $data->format('Y-m');
    }

    /**
     * Recalcula a competência das compras do cartão com data a partir do 1º dia
     * do mês anterior (decisão da 5.6), depois de mudar o dia de fechamento.
     * Chamado pela AtualizarCartaoAction, dentro da transação.
     *
     * @return int quantos lançamentos mudaram de mês
     */
    public function recalcularDoCartao(Cartao $cartao): int
    {
        $inicio = CarbonImmutable::now((string) config('app.timezone_negocio'))
            ->startOfMonth()
            ->subMonthNoOverflow()
            ->toDateString();

        return $cartao->lancamentos()
            ->where('data', '>=', $inicio)
            ->get()
            ->filter(function (Lancamento $lancamento) use ($cartao): bool {
                $lancamento->setRelation('cartao', $cartao);
                $lancamento->save();

                return $lancamento->wasChanged('competencia');
            })
            ->count();
    }
}
