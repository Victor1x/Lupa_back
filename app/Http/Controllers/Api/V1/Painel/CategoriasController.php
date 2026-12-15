<?php

namespace App\Http\Controllers\Api\V1\Painel;

use App\Actions\Painel\CalcularGastosPorCategoriaAction;
use App\DTOs\Painel\FiltroPainelData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Painel\FiltroPainelRequest;
use App\Http\Resources\CategoriasResource;
use App\Models\User;

final class CategoriasController extends Controller
{
    public function __invoke(FiltroPainelRequest $request, CalcularGastosPorCategoriaAction $action): CategoriasResource
    {
        /** @var User $user */
        $user = $request->user();

        $filtro = new FiltroPainelData(
            mes: $request->mes(),
            bancoId: $request->bancoId(),
            bancoSlug: $request->bancoSlug(),
        );

        return new CategoriasResource($action->execute($user, $filtro));
    }
}
