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
     * Recalcula a competência das compras do cartão que ainda podem estar numa fatura aberta:
     * as com data a partir do 1º dia do mês anterior (no fuso do negócio). Faturas antigas não mudam.
     */
    public function recalcularDoCartao(Cartao $cartao): void
    {
        $inicio = CarbonImmutable::now((string) config('app.timezone_negocio'))
            ->startOfMonth()
            ->subMonthNoOverflow()
            ->toDateString();

        $cartao->lancamentos()
            ->where('data', '>=', $inicio)
            ->get()
            ->each(function (Lancamento $lancamento) use ($cartao): void {
                $lancamento->setRelation('cartao', $cartao);
                $lancamento->save();
            });
    }
}
