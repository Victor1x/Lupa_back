<?php

namespace App\Services;

use App\Models\{Cartao, Fatura, Lancamento};
use Carbon\{CarbonImmutable, CarbonInterface};
use Illuminate\Support\Facades\DB;

/**
 * Mês (AAAA-MM) em que um lançamento conta.
 * Cartão: a fatura importada do banco cujo período (fechamento anterior → fechamento) contém a
 * data; a compra no dia do fechamento vai para a fatura seguinte. Sem fatura importada que cubra a
 * data (meses futuros, cartão manual), o dia de fechamento do cadastro (correção 19).
 * Sem cartão: o mês da própria data.
 * Parcela no dia do fechamento cuja seguinte já cai na fatura seguinte fica na fatura que fecha:
 * a mesma compra nunca tem duas parcelas na mesma fatura (correção 22).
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
     * Competência do lançamento: `calcular()` mais a regra das parcelas (correção 22). Usada pelo
     * evento `saving` do model.
     */
    public function doLancamento(Lancamento $lancamento): string
    {
        $cartao = $lancamento->cartao;
        $base   = $this->calcular($lancamento->data, $cartao);

        if ($cartao === null || $lancamento->parcelamento === null || $lancamento->parcela === null) {
            return $base;
        }

        /** @var array<int, string> $seguintes data (AAAA-MM-DD) das parcelas seguintes, pela parcela */
        $seguintes = Lancamento::query()
            ->where('cartao_id', $cartao->id)
            ->where('parcelamento', $lancamento->parcelamento)
            ->where('parcela', '>', $lancamento->parcela)
            ->when($lancamento->exists, fn ($q) => $q->whereKeyNot($lancamento->getKey()))
            ->orderBy('parcela')
            ->get(['parcela', 'data'])
            ->mapWithKeys(fn (Lancamento $irma): array => [(int) $irma->parcela => $irma->data->toDateString()])
            ->all();

        return $this->daParcela($lancamento->data->toDateString(), $seguintes, $cartao);
    }

    /**
     * Da última parcela para a primeira: uma parcela cuja seguinte caiu na mesma fatura volta para a
     * fatura do dia anterior. Só muda algo no dia do fechamento (nos outros dias o dia anterior está
     * na mesma fatura).
     *
     * @param  array<int, string>  $seguintes
     */
    private function daParcela(string $data, array $seguintes, Cartao $cartao): string
    {
        $seguinte = null;

        foreach ([...array_reverse(array_values($seguintes)), $data] as $dia) {
            $dataDaParcela = CarbonImmutable::parse($dia);
            $competencia   = $this->calcular($dataDaParcela, $cartao);
            $anterior      = $this->calcular($dataDaParcela->subDay(), $cartao);

            $seguinte = $competencia === $seguinte ? $anterior : $competencia;
        }

        return (string) $seguinte;
    }

    /**
     * Depois de gravar uma parcela, refaz as anteriores da mesma compra (a regra delas depende
     * desta). Grava direto na tabela, sem disparar os eventos de novo.
     */
    public function ajustarParcelasAnteriores(Lancamento $lancamento): void
    {
        if ($lancamento->cartao_id === null || $lancamento->parcelamento === null || (int) $lancamento->parcela <= 1) {
            return;
        }

        $anteriores = Lancamento::query()
            ->with('cartao')
            ->where('cartao_id', $lancamento->cartao_id)
            ->where('parcelamento', $lancamento->parcelamento)
            ->where('parcela', '<', $lancamento->parcela)
            ->orderByDesc('parcela')
            ->get();

        foreach ($anteriores as $anterior) {
            $nova = $this->doLancamento($anterior);

            if ($nova === $anterior->competencia) {
                return;
            }

            DB::table('lancamentos')->where('id', $anterior->id)->update(['competencia' => $nova]);
        }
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
