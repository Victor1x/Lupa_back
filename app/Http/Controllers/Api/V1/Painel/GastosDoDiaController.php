<?php

namespace App\Http\Controllers\Api\V1\Painel;

use App\Actions\Painel\ListarGastosDoDiaAction;
use App\DTOs\Painel\FiltroPainelData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Painel\GastosDoDiaRequest;
use App\Http\Resources\GastosDoDiaResource;
use App\Models\User;

final class GastosDoDiaController extends Controller
{
    public function __invoke(GastosDoDiaRequest $request, ListarGastosDoDiaAction $action): GastosDoDiaResource
    {
        /** @var User $user */
        $user = $request->user();

        $periodo = new FiltroPainelData(
            mes: $request->mes(),
            bancoId: $request->bancoId(),
            bancoSlug: $request->bancoSlug(),
        );

        return new GastosDoDiaResource($action->execute($user, $periodo, $request->filtro(), $request->dia()));
    }
}
