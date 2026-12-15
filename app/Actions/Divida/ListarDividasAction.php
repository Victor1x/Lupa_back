<?php

namespace App\Actions\Divida;

use App\Models\{Divida, User};
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class ListarDividasAction
{
    /**
     * Abertas primeiro, pelo próximo vencimento (as que ainda vencem neste mês, depois as do
     * mês seguinte, cada grupo pelo dia); depois as quitadas. Empate pela descrição.
     *
     * @return LengthAwarePaginator<int, Divida>
     */
    public function execute(User $user, ?int $bancoId, string $situacao, int $porPagina, CarbonImmutable $hoje): LengthAwarePaginator
    {
        return Divida::query()
            ->doUsuario($user)
            ->doBanco($bancoId)
            ->when($situacao === 'abertas', fn ($query) => $query->where('dividas.restante', '>', 0))
            ->when($situacao === 'quitadas', fn ($query) => $query->where('dividas.restante', 0))
            ->join('bancos', 'bancos.id', '=', 'dividas.banco_id')
            ->select('dividas.*', 'bancos.slug as banco_slug')
            ->orderByRaw('CASE WHEN dividas.restante > 0 THEN 0 ELSE 1 END')
            ->orderByRaw('CASE WHEN dividas.restante > 0 AND dividas.dia_vencimento < ? THEN 1 ELSE 0 END', [$hoje->day])
            ->orderByRaw('CASE WHEN dividas.restante > 0 THEN dividas.dia_vencimento ELSE 0 END')
            ->orderBy('dividas.descricao')
            ->orderBy('dividas.id')
            ->paginate($porPagina);
    }
}
