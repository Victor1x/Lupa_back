<?php

namespace App\Services;

use App\Enums\{SituacaoInvestimento, TipoInvestimento};
use App\Exceptions\Domain\InvestimentoNaoEncontradoException;
use App\Models\{Investimento, User};
use Illuminate\Support\Collection;

final class InvestimentoService
{
    /**
     * O investimento do id, se o usuário puder vê-lo. Não existe, foi apagado ou é de outro
     * usuário: 404, sem revelar qual dos casos.
     *
     * @throws InvestimentoNaoEncontradoException
     */
    public function doUsuario(User $user, int $id): Investimento
    {
        $investimento = Investimento::query()->with('banco')->find($id);

        if ($investimento === null || $user->cannot('view', $investimento)) {
            throw new InvestimentoNaoEncontradoException();
        }

        return $investimento;
    }

    /**
     * Totais da lista (regra I7), sem os resgatados. Aplicado e rendimento somam só quem
     * tem o valor (vazio não conta como zero; sem nenhum, null).
     *
     * @param  Collection<int, Investimento>  $investimentos
     * @return array{saldo: int, valor_aplicado: int|null, rendimento: int|null, por_tipo: list<array{tipo: string, rotulo: string, saldo: int, percentual: float}>, por_banco: list<array{banco: string, nome: string, saldo: int}>}
     */
    public function totais(Collection $investimentos): array
    {
        $contam = $investimentos->filter(fn (Investimento $investimento): bool => $investimento->situacao !== SituacaoInvestimento::Resgatado);
        $saldo  = (int) $contam->sum('saldo');

        $porTipo = $contam->groupBy(fn (Investimento $investimento): string => $investimento->tipo->value)
            ->map(fn (Collection $grupo, string $tipo): array => [
                'tipo'       => $tipo,
                'rotulo'     => TipoInvestimento::from($tipo)->label(),
                'saldo'      => (int) $grupo->sum('saldo'),
                'percentual' => $saldo === 0 ? 0.0 : round($grupo->sum('saldo') / abs($saldo) * 100, 1),
            ])
            ->sortByDesc('saldo')
            ->values()
            ->all();

        $porBanco = $contam->groupBy('banco_id')
            ->map(function (Collection $grupo): array {
                $banco = $grupo->firstOrFail()->banco;

                return ['banco' => $banco->slug, 'nome' => $banco->nome, 'saldo' => (int) $grupo->sum('saldo')];
            })
            ->sortByDesc('saldo')
            ->values()
            ->all();

        return [
            'saldo'          => $saldo,
            'valor_aplicado' => $this->somaDeQuemTem($contam, 'valor_aplicado'),
            'rendimento'     => $this->somaDeQuemTem($contam, 'rendimento'),
            'por_tipo'       => array_values($porTipo),
            'por_banco'      => array_values($porBanco),
        ];
    }

    /** @param Collection<int, Investimento> $investimentos */
    private function somaDeQuemTem(Collection $investimentos, string $campo): ?int
    {
        $comValor = $investimentos->filter(fn (Investimento $investimento): bool => $investimento->getAttribute($campo) !== null);

        return $comValor->isEmpty() ? null : (int) $comValor->sum($campo);
    }
}
