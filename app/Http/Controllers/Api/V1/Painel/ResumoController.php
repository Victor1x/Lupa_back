<?php

namespace App\Http\Controllers\Api\V1\Painel;

use App\Actions\Painel\CalcularResumoAction;
use App\DTOs\Painel\FiltroPainelData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Painel\FiltroPainelRequest;
use App\Http\Resources\ResumoResource;
use App\Models\User;

final class ResumoController extends Controller
{
    public function __invoke(FiltroPainelRequest $request, CalcularResumoAction $action): ResumoResource
    {
        /** @var User $user */
        $user = $request->user();

        $filtro = new FiltroPainelData(
            mes: $request->mes(),
            bancoId: $request->bancoId(),
            bancoSlug: $request->bancoSlug(),
        );

        return new ResumoResource($action->execute($user, $filtro));
    }
}
