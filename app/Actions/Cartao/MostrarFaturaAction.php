<?php

namespace App\Actions\Cartao;

use App\DTOs\Cartao\FaturaDoCartaoData;
use App\Enums\Natureza;
use App\Models\{Cartao, CartaoFinal, Fatura, Lancamento, User};
use App\Services\{FaturaService, LancamentoService};
use Carbon\CarbonImmutable;

final class MostrarFaturaAction
{
    public function __construct(private FaturaService $faturas)
    {
    }

    /**
     * Compras da competência (A4; estornos abatem), total e pagamentos da fatura (A5),
     * situação pela data de hoje (A6). Com `$final`, a lista traz só aquele número; o resumo
     * e os subtotais continuam da fatura inteira (A7).
     */
    public function execute(User $user, Cartao $cartao, string $competencia, ?CartaoFinal $final): FaturaDoCartaoData
    {
        $cartao->loadMissing(['banco', 'finais']);

        $compras = Lancamento::query()
            ->doUsuario($user)
            ->where('lancamentos.cartao_id', $cartao->id)
            ->where('lancamentos.natureza', Natureza::Gasto)
            ->where('lancamentos.competencia', $competencia)
            ->with(LancamentoService::RELACOES)
            ->orderByDesc('lancamentos.data')
            ->orderByRaw('lancamentos.hora IS NULL')
            ->orderByDesc('lancamentos.hora')
            ->orderByDesc('lancamentos.id')
            ->get();

        /** @var list<array{data: string, valor: int}> $pagamentos */
        $pagamentos = Lancamento::query()
            ->doUsuario($user)
            ->where('lancamentos.fatura_cartao_id', $cartao->id)
            ->where('lancamentos.fatura_competencia', $competencia)
            ->where('lancamentos.natureza', Natureza::PagamentoFatura)
            ->orderBy('lancamentos.data')
            ->orderBy('lancamentos.id')
            ->get()
            ->map(fn (Lancamento $pagamento): array => ['data' => $pagamento->data->toDateString(), 'valor' => $pagamento->valor])
            ->values()
            ->all();

        $doBanco = Fatura::query()->where('cartao_id', $cartao->id)->where('competencia', $competencia)->first();
        $gastos  = (int) $compras->sum('valor');
        $fatura  = $this->faturas->fatura($cartao, $competencia, $gastos, array_sum(array_column($pagamentos, 'valor')), $doBanco, $this->faturas->hoje());
        $fecha   = $this->fechamento($cartao, $competencia);

        $principal = $cartao->finais->sortBy([['virtual', 'asc'], ['final', 'asc']])->first(fn (CartaoFinal $numero): bool => !$numero->virtual);
        $lista     = $final === null ? $compras : $compras->where('cartao_final_id', $final->id);

        return new FaturaDoCartaoData(
            cartao: $cartao,
            finalPrincipal: $principal?->final,
            competencia: $competencia,
            situacao: $fatura['situacao'],
            inicio: $this->fechamento($cartao, $this->somarMeses($competencia, -1))->toDateString(),
            fim: $fecha->subDay()->toDateString(),
            fechamento: $fecha->toDateString(),
            vencimento: $fatura['vencimento'],
            resumo: [
                'gastos'           => $gastos,
                'total_banco'      => $doBanco?->total,
                'credito_anterior' => $this->creditoAnterior($cartao, $competencia),
                'pagamentos'       => $pagamentos,
                'pago'             => $fatura['pago'],
                'falta_pagar'      => $fatura['restante'],
            ],
            porNumero: $this->porNumero(array_values($compras->all())),
            finalFiltrado: $final?->id,
            lancamentos: array_values($lista->all()),
            competencias: $this->competencias($user, $cartao, $competencia),
        );
    }

    /**
     * Pago a mais na fatura importada da competência anterior: o banco desconta da seguinte (back
     * 23). Sem fatura anterior importada, ou paga exata ou a menos, 0.
     */
    private function creditoAnterior(Cartao $cartao, string $competencia): int
    {
        $anterior = Fatura::query()->where('cartao_id', $cartao->id)->where('competencia', $this->somarMeses($competencia, -1))->first(['total', 'pago']);

        return $anterior === null ? 0 : max(0, (int) $anterior->pago - $anterior->total);
    }

    /** Fechamento da fatura: o da fatura importada do banco; sem ela, o dia do cadastro. */
    private function fechamento(Cartao $cartao, string $competencia): CarbonImmutable
    {
        $doBanco = Fatura::query()->where('cartao_id', $cartao->id)->where('competencia', $competencia)->value('fechamento');

        if ($doBanco !== null) {
            return CarbonImmutable::parse(substr((string) $doBanco, 0, 10));
        }

        $mes = CarbonImmutable::createFromFormat('!Y-m', $competencia);

        if (!$mes instanceof CarbonImmutable) {
            throw new \InvalidArgumentException("Competência inválida: {$competencia}");
        }

        return $mes->setDay(min($cartao->dia_fechamento, $mes->daysInMonth));
    }

    private function somarMeses(string $mes, int $meses): string
    {
        return CarbonImmutable::parse("{$mes}-01")->addMonthsNoOverflow($meses)->format('Y-m');
    }

    /**
     * Subtotal por número, do maior para o menor; as compras sem número numa linha à parte (id null).
     *
     * @param  list<Lancamento>                                                                  $compras
     * @return list<array{id: ?int, final: ?string, apelido: ?string, virtual: bool, valor: int}>
     */
    private function porNumero(array $compras): array
    {
        $linhas = [];

        foreach ($compras as $compra) {
            $numero = $compra->cartaoFinal;
            $chave  = $numero === null ? 'sem' : (string) $numero->id;

            $linhas[$chave] ??= [
                'id'      => $numero?->id,
                'final'   => $numero?->final,
                'apelido' => $numero?->apelido,
                'virtual' => $numero !== null && $numero->virtual,
                'valor'   => 0,
            ];
            $linhas[$chave]['valor'] += $compra->valor;
        }

        $lista = array_values($linhas);
        usort($lista, fn (array $a, array $b): int => [$a['id'] === null, $b['valor']] <=> [$b['id'] === null, $a['valor']]);

        return $lista;
    }

    /**
     * Faturas do cartão para navegar ‹ ›: as competências com compra ou fatura importada, e a pedida.
     *
     * @return list<string>
     */
    private function competencias(User $user, Cartao $cartao, string $atual): array
    {
        $comCompra = Lancamento::query()
            ->doUsuario($user)
            ->where('lancamentos.cartao_id', $cartao->id)
            ->where('lancamentos.natureza', Natureza::Gasto)
            ->distinct()
            ->pluck('lancamentos.competencia')
            ->map(fn (mixed $competencia): string => (string) $competencia)
            ->all();

        $importadas = Fatura::query()->where('cartao_id', $cartao->id)->pluck('competencia')->map(fn (mixed $competencia): string => (string) $competencia)->all();

        $todas = array_values(array_unique([...$comCompra, ...$importadas, $atual]));
        sort($todas);

        return $todas;
    }
}
