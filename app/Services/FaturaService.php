<?php

namespace App\Services;

use App\Enums\{Natureza, SituacaoFatura};
use App\Models\{Cartao, Lancamento, User};
use Carbon\{CarbonImmutable, CarbonInterface};
use Illuminate\Support\Collection;

/**
 * Faturas de cartão: vencimento, quanto foi pago, quanto falta e a situação de cada uma.
 * A fatura de competência M é a que fecha no mês M.
 */
final class FaturaService
{
    public function __construct(private CompetenciaService $competencias)
    {
    }

    /** "Hoje" no fuso do negócio, à meia-noite. */
    public function hoje(): CarbonImmutable
    {
        return CarbonImmutable::now((string) config('app.timezone_negocio'))->startOfDay();
    }

    /**
     * Vencimento da fatura M: no próprio mês M se o vencimento vem depois do fechamento;
     * senão no mês seguinte. Dia que não existe no mês vira o último dia.
     */
    public function vencimento(Cartao $cartao, string $competencia): CarbonImmutable
    {
        $mes = CarbonImmutable::createFromFormat('!Y-m', $competencia, (string) config('app.timezone_negocio'));

        if ($mes === null) {
            throw new \InvalidArgumentException("Competência inválida: {$competencia}");
        }

        if ($cartao->dia_vencimento <= $cartao->dia_fechamento) {
            $mes = $mes->addMonthNoOverflow();
        }

        return $mes->setDay(min($cartao->dia_vencimento, $mes->daysInMonth));
    }

    /** Competência da fatura em que uma compra feita hoje cairia. */
    public function competenciaAberta(Cartao $cartao, CarbonInterface $hoje): string
    {
        return $this->competencias->calcular($hoje, $cartao);
    }

    public function situacao(Cartao $cartao, string $competencia, int $restante, CarbonImmutable $hoje): SituacaoFatura
    {
        $aberta = $this->competenciaAberta($cartao, $hoje);

        return match (true) {
            $restante <= 0                                               => SituacaoFatura::Paga,
            $competencia > $aberta                                       => SituacaoFatura::Futura,
            $competencia === $aberta                                     => SituacaoFatura::Aberta,
            $hoje->greaterThan($this->vencimento($cartao, $competencia)) => SituacaoFatura::Atrasada,
            default                                                      => SituacaoFatura::Fechada,
        };
    }

    /**
     * Faturas com algo a pagar de cada cartão (duas consultas: compras e pagamentos).
     * O restante nunca é negativo: fatura com valor ≤ 0 (crédito) e pagamento acima do valor
     * dão restante 0, ou seja, fatura paga, que não aparece e não abate as outras.
     *
     * @param  Collection<int, Cartao>                                                                                                        $cartoes
     * @return array<int, list<array{competencia: string, vencimento: string, situacao: SituacaoFatura, valor: int, pago: int, restante: int}>> por id do cartão
     */
    public function emAberto(User $user, Collection $cartoes, CarbonImmutable $hoje): array
    {
        if ($cartoes->isEmpty()) {
            return [];
        }

        $ids = $cartoes->pluck('id')->all();

        /** @var Collection<int, object{cartao_id: int|string, competencia: string, valor: int|string}> $compras */
        $compras = Lancamento::query()
            ->doUsuario($user)
            ->whereIn('lancamentos.cartao_id', $ids)
            ->where('lancamentos.natureza', Natureza::Gasto)
            ->groupBy('lancamentos.cartao_id', 'lancamentos.competencia')
            ->select('lancamentos.cartao_id', 'lancamentos.competencia')
            ->selectRaw('SUM(lancamentos.valor) as valor')
            ->orderBy('lancamentos.competencia')
            ->toBase()
            ->get();

        $pagos = [];

        Lancamento::query()
            ->doUsuario($user)
            ->whereIn('lancamentos.fatura_cartao_id', $ids)
            ->where('lancamentos.natureza', Natureza::PagamentoFatura)
            ->groupBy('lancamentos.fatura_cartao_id', 'lancamentos.fatura_competencia')
            ->select('lancamentos.fatura_cartao_id', 'lancamentos.fatura_competencia')
            ->selectRaw('SUM(lancamentos.valor) as valor')
            ->toBase()
            ->get()
            ->each(function (object $pagamento) use (&$pagos): void {
                /** @var object{fatura_cartao_id: int|string, fatura_competencia: string, valor: int|string} $pagamento */
                $pagos[(int) $pagamento->fatura_cartao_id][$pagamento->fatura_competencia] = (int) $pagamento->valor;
            });

        $porId     = $cartoes->keyBy('id');
        $resultado = [];

        foreach ($compras as $compra) {
            $valor = (int) $compra->valor;

            /** @var Cartao $cartao */
            $cartao   = $porId->get((int) $compra->cartao_id);
            $pago     = $pagos[$cartao->id][$compra->competencia] ?? 0;
            $restante = max(0, $valor - $pago);
            $situacao = $this->situacao($cartao, $compra->competencia, $restante, $hoje);

            if ($situacao === SituacaoFatura::Paga) {
                continue;
            }

            $resultado[$cartao->id][] = [
                'competencia' => $compra->competencia,
                'vencimento'  => $this->vencimento($cartao, $compra->competencia)->toDateString(),
                'situacao'    => $situacao,
                'valor'       => $valor,
                'pago'        => $pago,
                'restante'    => $restante,
            ];
        }

        return $resultado;
    }
}
