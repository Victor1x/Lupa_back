<?php

namespace App\Actions\Painel;

use App\DTOs\Painel\{CategoriasData, FiltroPainelData};
use App\Enums\FiltroGrafico;
use App\Exceptions\Domain\LancamentosNaoEncontradosException;
use App\Models\{Lancamento, User};
use Illuminate\Support\Collection;

final class CalcularGastosPorCategoriaAction
{
    public const string SEM_CATEGORIA = 'Sem categoria';

    public function execute(User $user, FiltroPainelData $filtro): CategoriasData
    {
        $query = Lancamento::query()
            ->doUsuario($user)
            ->doBanco($filtro->bancoId)
            ->where('lancamentos.competencia', $filtro->mes)
            ->leftJoin('categorias', 'categorias.id', '=', 'lancamentos.categoria_id');

        FiltroGrafico::Gastos->aplicar($query);

        /** @var Collection<int, object{slug: ?string, nome: ?string, cor: ?string, icone: ?string, valor: int|string, quantidade: int|string}> $linhas */
        $linhas = $query
            ->groupBy('categorias.id', 'categorias.slug', 'categorias.nome', 'categorias.cor', 'categorias.icone')
            ->select('categorias.slug', 'categorias.nome', 'categorias.cor', 'categorias.icone')
            ->selectRaw('SUM(lancamentos.valor) as valor, COUNT(*) as quantidade')
            ->toBase()
            ->get();

        if ($linhas->isEmpty()) {
            throw new LancamentosNaoEncontradosException();
        }

        $categorias = array_values($linhas
            ->map(fn (object $linha): array => [
                'slug'       => $linha->slug,
                'nome'       => $linha->nome ?? self::SEM_CATEGORIA,
                'cor'        => $linha->cor,
                'icone'      => $linha->icone,
                'valor'      => (int) $linha->valor,
                'quantidade' => (int) $linha->quantidade,
            ])
            ->sort(fn (array $a, array $b): int => [$b['valor'], $a['nome']] <=> [$a['valor'], $b['nome']])
            ->all());

        return new CategoriasData(
            mes: $filtro->mes,
            banco: $filtro->bancoSlug,
            total: array_sum(array_column($categorias, 'valor')),
            categorias: $categorias,
        );
    }
}
