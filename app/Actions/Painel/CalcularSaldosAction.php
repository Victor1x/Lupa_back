<?php

namespace App\Actions\Painel;

use App\DTOs\Painel\{FiltroBancoData, SaldosData};
use App\Enums\TipoConta;
use App\Exceptions\Domain\ContasNaoEncontradasException;
use App\Models\{Conta, User};
use Illuminate\Support\Collection;

final class CalcularSaldosAction
{
    public function execute(User $user, FiltroBancoData $filtro): SaldosData
    {
        /** @var Collection<int, object{slug: string, nome: string, tipo: string, saldo: int|string}> $linhas */
        $linhas = Conta::query()
            ->doUsuario($user)
            ->doBanco($filtro->bancoId)
            ->join('bancos', 'bancos.id', '=', 'contas.banco_id')
            ->groupBy('bancos.slug', 'bancos.nome', 'contas.tipo')
            ->select('bancos.slug', 'bancos.nome', 'contas.tipo')
            ->selectRaw('SUM(contas.saldo) as saldo')
            ->toBase()
            ->get();

        if ($linhas->isEmpty()) {
            throw new ContasNaoEncontradasException();
        }

        $total = (int) $linhas->sum(fn (object $linha): int => (int) $linha->saldo);

        return new SaldosData(
            banco: $filtro->bancoSlug,
            total: $total,
            porTipo: $this->porTipo($linhas, $total),
            porBanco: $this->porBanco($linhas),
        );
    }

    /**
     * Os dois tipos sempre presentes, na ordem do enum. Percentual com uma casa,
     * sobre o valor absoluto do total: saldo negativo dá percentual negativo.
     * O último tipo fecha a conta (100 com total positivo, −100 com total negativo)
     * para o arredondamento não dar 99,9 ou 100,1. Total zero → percentuais 0.
     *
     * @param  Collection<int, object{slug: string, nome: string, tipo: string, saldo: int|string}> $linhas
     * @return list<array{tipo: TipoConta, valor: int, percentual: float}>
     */
    private function porTipo(Collection $linhas, int $total): array
    {
        $tipos     = TipoConta::cases();
        $ultimo    = array_key_last($tipos);
        $acumulado = 0.0;
        $base      = abs($total);
        $soma      = $total > 0 ? 100.0 : -100.0;
        $resultado = [];

        foreach ($tipos as $indice => $tipo) {
            $valor = (int) $linhas
                ->where('tipo', $tipo->value)
                ->sum(fn (object $linha): int => (int) $linha->saldo);

            if ($total === 0) {
                $percentual = 0.0;
            } elseif ($indice === $ultimo) {
                $percentual = round($soma - $acumulado, 1);
            } else {
                $percentual = round($valor / $base * 100, 1);
                $acumulado += $percentual;
            }

            $resultado[] = ['tipo' => $tipo, 'valor' => $valor, 'percentual' => $percentual];
        }

        return $resultado;
    }

    /**
     * Um item por banco com conta, do maior saldo para o menor; empate pelo nome.
     *
     * @param  Collection<int, object{slug: string, nome: string, tipo: string, saldo: int|string}> $linhas
     * @return list<array{banco: string, saldo: int}>
     */
    private function porBanco(Collection $linhas): array
    {
        return array_values($linhas
            ->groupBy('slug')
            ->map(fn (Collection $doBanco, string $slug): array => [
                'banco' => $slug,
                'nome'  => (string) $doBanco->first()?->nome,
                'saldo' => (int) $doBanco->sum(fn (object $linha): int => (int) $linha->saldo),
            ])
            ->sort(fn (array $a, array $b): int => [$b['saldo'], $a['nome']] <=> [$a['saldo'], $b['nome']])
            ->map(fn (array $banco): array => ['banco' => $banco['banco'], 'saldo' => $banco['saldo']])
            ->all());
    }
}
