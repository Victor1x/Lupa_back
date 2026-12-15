<?php

namespace App\Actions\Painel;

use App\DTOs\Painel\{FiltroPainelData, GastosMensaisData};
use App\Enums\FiltroGrafico;
use App\Exceptions\Domain\LancamentosNaoEncontradosException;
use App\Models\{Lancamento, User};
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

final class CalcularGastosMensaisAction
{
    public function execute(User $user, FiltroPainelData $periodo, FiltroGrafico $filtro): GastosMensaisData
    {
        $meses = $this->ultimosDozeMeses($periodo->mes);

        $query = Lancamento::query()
            ->doUsuario($user)
            ->doBanco($periodo->bancoId)
            ->whereBetween('lancamentos.competencia', [$meses[0], $meses[11]])
            ->join('bancos', 'bancos.id', '=', 'lancamentos.banco_id');

        $filtro->aplicar($query);

        /** @var Collection<int, object{competencia: string, slug: string, nome: string, total: int|string}> $linhas */
        $linhas = $query
            ->groupBy('lancamentos.competencia', 'bancos.slug', 'bancos.nome')
            ->select('lancamentos.competencia', 'bancos.slug', 'bancos.nome')
            ->selectRaw('SUM(lancamentos.valor) as total')
            ->toBase()
            ->get();

        if ($linhas->isEmpty()) {
            throw new LancamentosNaoEncontradosException();
        }

        /** @var list<string> $bancos */
        $bancos = $linhas
            ->sortBy(fn (object $linha): string => $linha->nome . '|' . $linha->slug)
            ->pluck('slug')
            ->unique()
            ->values()
            ->all();

        return new GastosMensaisData(
            filtro: $filtro,
            ate: $periodo->mes,
            banco: $periodo->bancoSlug,
            bancos: $bancos,
            meses: $this->serie($meses, $bancos, $linhas),
        );
    }

    /**
     * Os 12 meses que terminam em `$ate`, do mais antigo ao mais novo.
     * O `!` zera o dia: sem ele, num dia 31, "fevereiro" viraria março.
     *
     * @return list<string>
     */
    private function ultimosDozeMeses(string $ate): array
    {
        $ultimo = CarbonImmutable::createFromFormat('!Y-m', $ate);

        if (!$ultimo instanceof CarbonImmutable) {
            throw new \InvalidArgumentException("Mês inválido: {$ate}");
        }

        return array_map(
            fn (int $voltar): string => $ultimo->subMonthsNoOverflow($voltar)->format('Y-m'),
            range(11, 0),
        );
    }

    /**
     * Uma linha por mês, com todos os bancos (zero onde não houve lançamento).
     *
     * @param  list<string>                                                                     $meses
     * @param  list<string>                                                                     $bancos
     * @param  Collection<int, object{competencia: string, slug: string, nome: string, total: int|string}> $linhas
     * @return list<array{mes: string, total: int, por_banco: array<string, int>}>
     */
    private function serie(array $meses, array $bancos, Collection $linhas): array
    {
        $totais = [];

        foreach ($linhas as $linha) {
            $totais[$linha->competencia][$linha->slug] = (int) $linha->total;
        }

        return array_map(function (string $mes) use ($bancos, $totais): array {
            $porBanco = [];

            foreach ($bancos as $banco) {
                $porBanco[$banco] = $totais[$mes][$banco] ?? 0;
            }

            return ['mes' => $mes, 'total' => array_sum($porBanco), 'por_banco' => $porBanco];
        }, $meses);
    }
}
