<?php

namespace App\Services;

use App\Models\{Cartao, Fatura, Lancamento};
use Carbon\{CarbonImmutable, CarbonInterface};

/**
 * Mês (AAAA-MM) em que um lançamento conta.
 * Cartão: a fatura importada do banco cujo período (fechamento anterior → fechamento) contém a
 * data; a compra no dia do fechamento vai para a fatura seguinte. Sem fatura importada que cubra a
 * data (meses futuros, cartão manual), o dia de fechamento do cadastro (correção 19).
 * Sem cartão: o mês da própria data.
 */
final class CompetenciaService
{
    public function calcular(CarbonInterface $data, ?Cartao $cartao): string
    {
        if ($cartao === null) {
            return $data->format('Y-m');
        }

        return $this->pelasFaturas($data, $cartao) ?? $this->peloDiaDeFechamento($data, $cartao);
    }

    /**
     * Pelas datas de fechamento reais das faturas importadas. A primeira fatura cobre o mês antes
     * do fechamento dela; depois da última, vale o dia do cadastro (nunca antes da última fatura).
     */
    private function pelasFaturas(CarbonInterface $data, Cartao $cartao): ?string
    {
        if (!$cartao->exists) {
            return null;
        }

        $dia      = $data->toDateString();
        $faturas  = Fatura::query()->where('cartao_id', $cartao->id)->whereNotNull('fechamento');
        $proxima  = (clone $faturas)->whereDate('fechamento', '>', $dia)->orderBy('fechamento')->first(['competencia', 'fechamento']);
        $anterior = (clone $faturas)->whereDate('fechamento', '<=', $dia)->orderByDesc('fechamento')->first(['competencia', 'fechamento']);
        $peloDia  = $this->peloDiaDeFechamento($data, $cartao);

        if ($proxima !== null && $anterior !== null) {
            return $proxima->competencia;
        }

        if ($proxima !== null) {
            $inicio = CarbonImmutable::parse((string) $proxima->fechamento?->toDateString())->subMonthNoOverflow()->toDateString();

            return $dia >= $inicio ? $proxima->competencia : min($peloDia, $this->somarMeses($proxima->competencia, -1));
        }

        return $anterior === null ? null : max($peloDia, $this->somarMeses($anterior->competencia, 1));
    }

    /** No dia do fechamento ou depois → fatura seguinte. */
    private function peloDiaDeFechamento(CarbonInterface $data, Cartao $cartao): string
    {
        $fechamento = min($cartao->dia_fechamento, $data->daysInMonth);

        return $data->day >= $fechamento
            ? $data->copy()->startOfMonth()->addMonth()->format('Y-m')
            : $data->format('Y-m');
    }

    private function somarMeses(string $mes, int $meses): string
    {
        return CarbonImmutable::parse("{$mes}-01")->addMonthsNoOverflow($meses)->format('Y-m');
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
        return $this->recalcularDesde($cartao, $this->inicioDoRecalculo());
    }

    /** 1º dia do mês anterior: onde começa o recálculo depois de mudar o dia de fechamento. */
    public function inicioDoRecalculo(): string
    {
        return CarbonImmutable::now((string) config('app.timezone_negocio'))
            ->startOfMonth()
            ->subMonthNoOverflow()
            ->toDateString();
    }

    /**
     * Recalcula a competência das compras do cartão com data a partir de `$desde` (AAAA-MM-DD):
     * usado quando uma fatura é importada ou muda de fechamento (correção 19).
     *
     * @return int quantos lançamentos mudaram de mês
     */
    public function recalcularDesde(Cartao $cartao, string $desde): int
    {
        return $cartao->lancamentos()
            ->where('data', '>=', $desde)
            ->get()
            ->filter(function (Lancamento $lancamento) use ($cartao): bool {
                $lancamento->setRelation('cartao', $cartao);
                $lancamento->save();

                return $lancamento->wasChanged('competencia');
            })
            ->count();
    }
}
