<?php

namespace App\Services;

use App\Models\Cartao;
use Carbon\CarbonInterface;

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
}
