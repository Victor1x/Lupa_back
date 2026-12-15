<?php

namespace App\Http\Controllers\Api\V1\Painel;

use App\Actions\Painel\CalcularGastosMensaisAction;
use App\DTOs\Painel\FiltroPainelData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Painel\FiltroGraficoRequest;
use App\Http\Resources\GastosMensaisResource;
use App\Models\User;

final class GastosMensaisController extends Controller
{
    public function __invoke(FiltroGraficoRequest $request, CalcularGastosMensaisAction $action): GastosMensaisResource
    {
        /** @var User $user */
        $user = $request->user();

        $periodo = new FiltroPainelData(
            mes: $request->mes(),
            bancoId: $request->bancoId(),
            bancoSlug: $request->bancoSlug(),
        );

        return new GastosMensaisResource($action->execute($user, $periodo, $request->filtro()));
    }
}
