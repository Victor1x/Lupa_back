<?php

namespace App\Http\Controllers\Api\V1\Parcelamento;

use App\Actions\Parcelamento\AtualizarParcelamentoAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Parcelamento\AtualizarParcelamentoRequest;
use App\Http\Resources\ParcelamentoResource;
use App\Models\User;

final class UpdateController extends Controller
{
    public function __invoke(AtualizarParcelamentoRequest $request, AtualizarParcelamentoAction $action): ParcelamentoResource
    {
        /** @var User $user */
        $user = $request->user();

        return new ParcelamentoResource($action->execute(
            $user,
            $request->parcelas(),
            $request->dados(),
            $request->quantidadeDeParcelas(),
            $request->refazOPlano(),
        ));
    }
}
