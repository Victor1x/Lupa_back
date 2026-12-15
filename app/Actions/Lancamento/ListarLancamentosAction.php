<?php

namespace App\Actions\Lancamento;

use App\DTOs\Lancamento\FiltroLancamentosData;
use App\Models\{Lancamento, User};
use App\Services\LancamentoService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

final class ListarLancamentosAction
{
    /**
     * Os lançamentos do usuário, do mais recente para o mais antigo: data, depois hora
     * (sem hora por último no dia), depois id.
     *
     * @return LengthAwarePaginator<int, Lancamento>
     */
    public function execute(User $user, FiltroLancamentosData $filtro): LengthAwarePaginator
    {
        return Lancamento::query()
            ->with(LancamentoService::RELACOES)
            ->doUsuario($user)
            ->doBanco($filtro->bancoId)
            ->when($filtro->mes !== null, fn (Builder $query) => $query->where('lancamentos.competencia', $filtro->mes))
            ->when($filtro->natureza !== null, fn (Builder $query) => $query->where('lancamentos.natureza', $filtro->natureza))
            ->when($filtro->cartaoId !== null, fn (Builder $query) => $query->where('lancamentos.cartao_id', $filtro->cartaoId))
            ->when($filtro->categoria === 'sem', fn (Builder $query) => $query->whereNull('lancamentos.categoria_id'))
            ->when(
                $filtro->categoria !== null && $filtro->categoria !== 'sem',
                fn (Builder $query) => $query->whereHas('categoria', fn (Builder $categoria) => $categoria->where('slug', $filtro->categoria)),
            )
            ->when($filtro->busca !== null, fn (Builder $query) => $query->where(
                'lancamentos.descricao',
                'like',
                '%' . addcslashes((string) $filtro->busca, '%_\\') . '%',
            ))
            ->orderByDesc('lancamentos.data')
            ->orderByRaw('lancamentos.hora IS NULL')
            ->orderByDesc('lancamentos.hora')
            ->orderByDesc('lancamentos.id')
            ->paginate($filtro->porPagina);
    }
}
