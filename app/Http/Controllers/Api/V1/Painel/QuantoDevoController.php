<?php

namespace App\Http\Controllers\Api\V1\Painel;

use App\Actions\Painel\CalcularQuantoDevoAction;
use App\DTOs\Painel\FiltroBancoData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Painel\FiltroBancoRequest;
use App\Http\Resources\QuantoDevoResource;
use App\Models\User;

final class QuantoDevoController extends Controller
{
    public function __invoke(FiltroBancoRequest $request, CalcularQuantoDevoAction $action): QuantoDevoResource
    {
        /** @var User $user */
        $user = $request->user();

        $filtro = new FiltroBancoData(
            bancoId: $request->bancoId(),
            bancoSlug: $request->bancoSlug(),
        );

        return new QuantoDevoResource($action->execute($user, $filtro));
    }
}
