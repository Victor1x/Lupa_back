<?php

namespace App\Services;

use App\Enums\{Natureza, SituacaoFatura};
use App\Models\{Cartao, Fatura, Lancamento, User};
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
     * @return array<int, list<array{competencia: string, vencimento: string, situacao: SituacaoFatura, valor: int, pago: int, restante: int, origem: string}>> por id do cartão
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

        // Faturas fechadas que o banco informou (12.4): mandam no valor, no vencimento e na situação.
        $doBanco = [];

        Fatura::query()->whereIn('cartao_id', $ids)->get()->each(function (Fatura $fatura) use (&$doBanco): void {
            $doBanco[$fatura->cartao_id][$fatura->competencia] = $fatura;
        });

        $calculadas = [];

        foreach ($compras as $compra) {
            $calculadas[(int) $compra->cartao_id][$compra->competencia] = (int) $compra->valor;
        }

        $porId     = $cartoes->keyBy('id');
        $resultado = [];

        foreach ($ids as $id) {
            /** @var Cartao $cartao */
            $cartao       = $porId->get($id);
            $competencias = array_unique([...array_keys($calculadas[$id] ?? []), ...array_keys($doBanco[$id] ?? [])]);
            sort($competencias);

            foreach ($competencias as $competencia) {
                $pagoNoLupa = $pagos[$id][$competencia] ?? 0;
                $fatura     = $this->fatura($cartao, $competencia, $calculadas[$id][$competencia] ?? 0, $pagoNoLupa, $doBanco[$id][$competencia] ?? null, $hoje);

                if ($fatura['situacao'] !== SituacaoFatura::Paga) {
                    $resultado[$id][] = $fatura;
                }
            }
        }

        return $resultado;
    }

    /**
     * Uma fatura do cartão. Com a fatura do banco: total e vencimento dela, e o pago é o maior
     * entre o que o banco informa e os pagamentos ligados no Lupa (nunca soma: seria o mesmo
     * dinheiro contado duas vezes). Sem ela: calculada pelas compras, como antes.
     *
     * @return array{competencia: string, vencimento: string, situacao: SituacaoFatura, valor: int, pago: int, restante: int, origem: string}
     */
    private function fatura(Cartao $cartao, string $competencia, int $calculada, int $pagoNoLupa, ?Fatura $doBanco, CarbonImmutable $hoje): array
    {
        if ($doBanco === null) {
            $restante = max(0, $calculada - $pagoNoLupa);

            return [
                'competencia' => $competencia,
                'vencimento'  => $this->vencimento($cartao, $competencia)->toDateString(),
                'situacao'    => $this->situacao($cartao, $competencia, $restante, $hoje),
                'valor'       => $calculada,
                'pago'        => $pagoNoLupa,
                'restante'    => $restante,
                'origem'      => 'calculada',
            ];
        }

        $pago       = max($doBanco->pago, $pagoNoLupa);
        $restante   = max(0, $doBanco->total - $pago);
        $vencimento = CarbonImmutable::parse($doBanco->vencimento->toDateString(), (string) config('app.timezone_negocio'));

        return [
            'competencia' => $competencia,
            'vencimento'  => $vencimento->toDateString(),
            'situacao'    => match (true) {
                $restante <= 0                  => SituacaoFatura::Paga,
                $hoje->greaterThan($vencimento) => SituacaoFatura::Atrasada,
                default                         => SituacaoFatura::Fechada,
            },
            'valor'    => $doBanco->total,
            'pago'     => $pago,
            'restante' => $restante,
            'origem'   => 'banco',
        ];
    }
}
