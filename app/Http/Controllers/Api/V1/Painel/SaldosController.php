<?php

namespace App\Http\Controllers\Api\V1\Painel;

use App\Actions\Painel\CalcularSaldosAction;
use App\DTOs\Painel\FiltroBancoData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Painel\FiltroBancoRequest;
use App\Http\Resources\SaldosResource;
use App\Models\User;

final class SaldosController extends Controller
{
    public function __invoke(FiltroBancoRequest $request, CalcularSaldosAction $action): SaldosResource
    {
        /** @var User $user */
        $user = $request->user();

        $filtro = new FiltroBancoData(
            bancoId: $request->bancoId(),
            bancoSlug: $request->bancoSlug(),
        );

        return new SaldosResource($action->execute($user, $filtro));
    }
}
