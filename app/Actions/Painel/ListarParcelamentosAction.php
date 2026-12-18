<?php

namespace App\Actions\Painel;

use App\DTOs\Painel\{FiltroBancoData, ParcelamentosData};
use App\Enums\Natureza;
use App\Models\{Cartao, Lancamento, User};
use App\Services\{CompetenciaService, FaturaService};
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Compras parceladas do cartão com o histórico de cada parcela e os totais do card (nota 17).
 *
 * A Pluggy só manda as parcelas que o banco já informou; as que faltam são calculadas a partir
 * da parcela existente mais próxima (um mês por parcela, mesmo dia):
 * - `lancada`: existe no Lupa e a data já chegou;  `futura`: existe e ainda vai cair;
 * - `sem_dado`: não existe e a data estimada já passou;  `prevista`: não existe e ainda vai cair.
 *
 * @phpstan-type Parcela array{numero: int, data: string, mes_fatura: string, valor: int, situacao: string, lancamento: int|null}
 * @phpstan-type Compra array{
 *     id: string,
 *     descricao: string,
 *     categoria: string|null,
 *     banco: string,
 *     cartao: array{id: int, nome: string},
 *     final: array{final: string, apelido: string|null}|null,
 *     data_compra: string,
 *     valor_parcela: int,
 *     valor_total: int,
 *     total_parcelas: int,
 *     pagas: int,
 *     restantes: int,
 *     valor_restante: int,
 *     quitado: bool,
 *     proxima_data: string|null,
 *     proxima_prevista: bool,
 *     ultima_data: string,
 *     parcelas_previstas: int,
 *     historico: list<Parcela>
 * }
 */
final class ListarParcelamentosAction
{
    public const string LANCADA = 'lancada';

    public const string FUTURA = 'futura';

    public const string PREVISTA = 'prevista';

    public const string SEM_DADO = 'sem_dado';

    public function __construct(
        private FaturaService $faturas,
        private CompetenciaService $competencias,
    ) {
    }

    public function execute(User $user, FiltroBancoData $filtro, ?string $mes): ParcelamentosData
    {
        $hoje       = $this->faturas->hoje();
        $referencia = $mes ?? $hoje->format('Y-m');
        $proximo    = CarbonImmutable::parse("{$referencia}-01")->addMonthNoOverflow()->format('Y-m');

        $compras = array_values(Lancamento::query()
            ->doUsuario($user)
            ->doBanco($filtro->bancoId)
            ->whereNotNull('lancamentos.parcelamento')
            ->whereNotNull('lancamentos.cartao_id')
            ->where('lancamentos.natureza', Natureza::Gasto)
            ->where('lancamentos.valor', '>', 0) // estorno (gasto negativo) não é parcela de compra
            ->with(['banco', 'cartao', 'cartaoFinal', 'categoria'])
            ->orderBy('lancamentos.parcela')
            ->get()
            ->groupBy('parcelamento')
            ->map(fn (Collection $parcelas): array => $this->compra($parcelas->values(), $hoje))
            ->all());

        $lista      = [];
        $faltaPagar = 0;

        foreach ($compras as $compra) {
            if (!$compra['quitado']) {
                $faltaPagar += $compra['valor_restante'];
            }

            $noMes = $mes === null ? null : $this->parcelaDoMes($compra['historico'], $mes);

            // Sem mês: as em andamento. Com mês: toda compra com parcela nele (inclusive a última).
            if ($mes === null ? $compra['quitado'] : $noMes === null) {
                continue;
            }

            $lista[] = [
                ...$compra,
                'parcela_no_mes' => $noMes === null ? null : ['numero' => $noMes['numero'], 'valor' => $noMes['valor'], 'situacao' => $noMes['situacao']],
            ];
        }

        // Do maior "falta pagar" para o menor (a quitada, com zero, vai para o fim); empate pela
        // próxima parcela e pela descrição (correção 19).
        usort($lista, fn (array $a, array $b): int => [$b['valor_restante'], $a['proxima_data'] ?? '9999-12-31', $a['descricao']]
            <=> [$a['valor_restante'], $b['proxima_data'] ?? '9999-12-31', $b['descricao']]);

        return new ParcelamentosData(
            banco: $filtro->bancoSlug,
            mes: $mes,
            totais: [
                'mes'                 => $referencia,
                'proximo_mes'         => $proximo,
                'parcelas_do_mes'     => $this->somaNoMes($compras, $referencia),
                'parcelas_do_proximo' => $this->somaNoMes($compras, $proximo),
                'falta_pagar'         => $faltaPagar,
            ],
            compras: $lista,
        );
    }

    /**
     * Uma compra: as parcelas que existem + as calculadas, da 1ª à última.
     *
     * @param Collection<int, Lancamento> $parcelas parcelas da mesma compra, em ordem
     * @return Compra
     */
    private function compra(Collection $parcelas, CarbonImmutable $hoje): array
    {
        /** @var Lancamento $primeira */
        $primeira = $parcelas->first();
        /** @var Lancamento $ultima */
        $ultima    = $parcelas->last();
        $porNumero = $parcelas->keyBy('parcela');
        $total     = max((int) $primeira->parcelas, (int) $ultima->parcela);
        /** @var Cartao $cartao */
        $cartao = $primeira->cartao;

        /** @var list<Parcela> $historico */
        $historico = [];

        for ($numero = 1; $numero <= $total; $numero++) {
            $existente = $porNumero->get($numero);

            if ($existente instanceof Lancamento) {
                $data        = CarbonImmutable::parse($existente->data->toDateString());
                $historico[] = [
                    'numero'     => $numero,
                    'data'       => $data->toDateString(),
                    'mes_fatura' => (string) $existente->competencia,
                    'valor'      => $existente->valor,
                    'situacao'   => $data->lessThanOrEqualTo($hoje) ? self::LANCADA : self::FUTURA,
                    'lancamento' => $existente->id,
                ];

                continue;
            }

            // A existente mais próxima antes desta parcela; sem nenhuma antes, a primeira depois.
            $base        = $parcelas->last(fn (Lancamento $parcela): bool => $parcela->parcela < $numero) ?? $primeira;
            $data        = CarbonImmutable::parse($base->data->toDateString())->addMonthsNoOverflow($numero - (int) $base->parcela);
            $historico[] = [
                'numero'     => $numero,
                'data'       => $data->toDateString(),
                'mes_fatura' => $this->competencias->calcular($data, $cartao),
                'valor'      => $base->valor,
                'situacao'   => $data->lessThanOrEqualTo($hoje) ? self::SEM_DADO : self::PREVISTA,
                'lancamento' => null,
            ];
        }

        $pagas         = 0;
        $valorTotal    = 0;
        $valorRestante = 0;
        $previstas     = 0;
        $proxima       = null;

        foreach ($historico as $parcela) {
            $valorTotal += $parcela['valor'];
            $previstas += $parcela['situacao'] === self::PREVISTA ? 1 : 0;

            if (in_array($parcela['situacao'], [self::LANCADA, self::SEM_DADO], true)) {
                $pagas++;

                continue;
            }

            $valorRestante += $parcela['valor'];
            $proxima ??= $parcela;
        }

        $final = $primeira->cartaoFinal;

        return [
            'id'                 => (string) $primeira->parcelamento,
            'descricao'          => $primeira->descricao,
            'categoria'          => $primeira->categoria?->nome,
            'banco'              => $primeira->banco->slug,
            'cartao'             => ['id' => $cartao->id, 'nome' => $cartao->nome],
            'final'              => $final === null ? null : ['final' => $final->final, 'apelido' => $final->apelido],
            'data_compra'        => $historico[0]['data'],
            'valor_parcela'      => $ultima->valor,
            'valor_total'        => $valorTotal,
            'total_parcelas'     => $total,
            'pagas'              => $pagas,
            'restantes'          => $total - $pagas,
            'valor_restante'     => $valorRestante,
            'quitado'            => $proxima === null,
            'proxima_data'       => $proxima['data'] ?? null,
            'proxima_prevista'   => ($proxima['situacao'] ?? null) === self::PREVISTA,
            'ultima_data'        => $historico[$total - 1]['data'],
            'parcelas_previstas' => $previstas,
            'historico'          => $historico,
        ];
    }

    /**
     * Parcela da compra na fatura do mês, ou null.
     *
     * @param list<Parcela> $historico
     * @return Parcela|null
     */
    private function parcelaDoMes(array $historico, string $mes): ?array
    {
        foreach ($historico as $parcela) {
            if ($parcela['mes_fatura'] === $mes) {
                return $parcela;
            }
        }

        return null;
    }

    /**
     * Soma das parcelas de todas as compras (inclusive as quitadas) na fatura do mês: todas as
     * parcelas da compra que caem nela, não só a primeira (correção 19).
     *
     * @param list<Compra> $compras
     */
    private function somaNoMes(array $compras, string $mes): int
    {
        $soma = 0;

        foreach ($compras as $compra) {
            foreach ($compra['historico'] as $parcela) {
                $soma += $parcela['mes_fatura'] === $mes ? $parcela['valor'] : 0;
            }
        }

        return $soma;
    }
}
