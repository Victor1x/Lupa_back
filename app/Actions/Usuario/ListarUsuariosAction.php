<?php

namespace App\Actions\Usuario;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class ListarUsuariosAction
{
    /** @return LengthAwarePaginator<int, User> */
    public function execute(?string $busca, string $situacao, int $porPagina): LengthAwarePaginator
    {
        return User::query()
            ->when($situacao === 'ativos', fn ($query) => $query->whereNull('desativado_em'))
            ->when($situacao === 'desativados', fn ($query) => $query->whereNotNull('desativado_em'))
            ->when($busca !== null, function ($query) use ($busca): void {
                $termo = '%' . addcslashes((string) $busca, '\\%_') . '%';
                $query->where(fn ($onde) => $onde->where('name', 'like', $termo)->orWhere('username', 'like', $termo));
            })
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($porPagina);
    }
}
