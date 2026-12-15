<?php

namespace App\Http\Controllers\Api\V1\Painel;

use App\Actions\Painel\CalcularCartoesAction;
use App\DTOs\Painel\FiltroPainelData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Painel\FiltroPainelRequest;
use App\Http\Resources\CartoesResource;
use App\Models\User;

final class CartoesController extends Controller
{
    public function __invoke(FiltroPainelRequest $request, CalcularCartoesAction $action): CartoesResource
    {
        /** @var User $user */
        $user = $request->user();

        $filtro = new FiltroPainelData(
            mes: $request->mes(),
            bancoId: $request->bancoId(),
            bancoSlug: $request->bancoSlug(),
        );

        return new CartoesResource($action->execute($user, $filtro));
    }
}
