<?php

namespace App\Http\Controllers\Api\V1\Painel;

use App\Actions\Painel\ListarParcelamentosAction;
use App\DTOs\Painel\FiltroBancoData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Painel\FiltroParcelamentosRequest;
use App\Http\Resources\ParcelamentosResource;
use App\Models\User;

final class ParcelamentosController extends Controller
{
    public function __invoke(FiltroParcelamentosRequest $request, ListarParcelamentosAction $action): ParcelamentosResource
    {
        /** @var User $user */
        $user = $request->user();

        $filtro = new FiltroBancoData(
            bancoId: $request->bancoId(),
            bancoSlug: $request->bancoSlug(),
        );

        return new ParcelamentosResource($action->execute($user, $filtro, $request->mesEscolhido()));
    }
}
