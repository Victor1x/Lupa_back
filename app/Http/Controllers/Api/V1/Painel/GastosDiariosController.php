<?php

namespace App\Http\Controllers\Api\V1\Painel;

use App\Actions\Painel\CalcularGastosDiariosAction;
use App\DTOs\Painel\FiltroPainelData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Painel\FiltroGraficoRequest;
use App\Http\Resources\GastosDiariosResource;
use App\Models\User;

final class GastosDiariosController extends Controller
{
    public function __invoke(FiltroGraficoRequest $request, CalcularGastosDiariosAction $action): GastosDiariosResource
    {
        /** @var User $user */
        $user = $request->user();

        $periodo = new FiltroPainelData(
            mes: $request->mes(),
            bancoId: $request->bancoId(),
            bancoSlug: $request->bancoSlug(),
        );

        return new GastosDiariosResource($action->execute($user, $periodo, $request->filtro()));
    }
}
