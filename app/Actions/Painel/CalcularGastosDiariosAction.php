<?php

namespace App\Actions\Painel;

use App\DTOs\Painel\{FiltroPainelData, GastosDiariosData};
use App\Enums\FiltroGrafico;
use App\Exceptions\Domain\LancamentosNaoEncontradosException;
use App\Models\{Lancamento, User};
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

final class CalcularGastosDiariosAction
{
    /**
     * Mesmo filtro e mesma competência do gráfico mensal (A1): a soma dos dias é a barra do mês.
     * Agrupa pela data real; a compra no cartão do fim do mês anterior aparece no dia dela.
     */
    public function execute(User $user, FiltroPainelData $periodo, FiltroGrafico $filtro): GastosDiariosData
    {
        $query = Lancamento::query()
            ->doUsuario($user)
            ->doBanco($periodo->bancoId)
            ->where('lancamentos.competencia', $periodo->mes)
            ->join('bancos', 'bancos.id', '=', 'lancamentos.banco_id');

        $filtro->aplicar($query);

        /** @var Collection<int, object{dia: string, slug: string, nome: string, total: int|string}> $linhas */
        $linhas = $query
            ->groupByRaw('DATE(lancamentos.data), bancos.slug, bancos.nome')
            ->selectRaw('DATE(lancamentos.data) as dia, bancos.slug, bancos.nome, SUM(lancamentos.valor) as total')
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

        $dias = $this->serie($this->diasDoMes($periodo->mes), $bancos, $linhas);

        return new GastosDiariosData(
            filtro: $filtro,
            mes: $periodo->mes,
            banco: $periodo->bancoSlug,
            total: array_sum(array_column($dias, 'total')),
            bancos: $bancos,
            dias: $dias,
        );
    }

    /** @return list<string> todos os dias do mês, AAAA-MM-DD */
    private function diasDoMes(string $mes): array
    {
        $primeiro = CarbonImmutable::createFromFormat('!Y-m', $mes);

        if (!$primeiro instanceof CarbonImmutable) {
            throw new \InvalidArgumentException("Mês inválido: {$mes}");
        }

        return array_map(
            fn (int $dia): string => $primeiro->setDay($dia)->toDateString(),
            range(1, $primeiro->daysInMonth),
        );
    }

    /**
     * Uma linha por dia (os do mês e os de fora que têm valor), em ordem, com todos os bancos.
     *
     * @param  list<string>                                                                   $diasDoMes
     * @param  list<string>                                                                   $bancos
     * @param  Collection<int, object{dia: string, slug: string, nome: string, total: int|string}> $linhas
     * @return list<array{dia: string, total: int, por_banco: array<string, int>}>
     */
    private function serie(array $diasDoMes, array $bancos, Collection $linhas): array
    {
        $totais = [];

        foreach ($linhas as $linha) {
            $dia                        = substr((string) $linha->dia, 0, 10);
            $totais[$dia][$linha->slug] = ($totais[$dia][$linha->slug] ?? 0) + (int) $linha->total;
        }

        $dias = array_values(array_unique([...$diasDoMes, ...array_map('strval', array_keys($totais))]));
        sort($dias);

        return array_map(function (string $dia) use ($bancos, $totais): array {
            $porBanco = [];

            foreach ($bancos as $banco) {
                $porBanco[$banco] = $totais[$dia][$banco] ?? 0;
            }

            return ['dia' => $dia, 'total' => array_sum($porBanco), 'por_banco' => $porBanco];
        }, $dias);
    }
}
