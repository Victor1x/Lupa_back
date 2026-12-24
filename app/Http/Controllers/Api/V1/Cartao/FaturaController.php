<?php

namespace App\Http\Controllers\Api\V1\Cartao;

use App\Actions\Cartao\MostrarFaturaAction;
use App\Exceptions\Domain\FinalDeOutroCartaoException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Cartao\FaturaRequest;
use App\Http\Resources\FaturaDoCartaoResource;
use App\Models\{CartaoFinal, User};
use App\Services\CartaoService;

final class FaturaController extends Controller
{
    /** Cartão de outro usuário → 404 (A8); número que não é deste cartão → 422. */
    public function __invoke(FaturaRequest $request, int $cartao, CartaoService $cartoes, MostrarFaturaAction $action): FaturaDoCartaoResource
    {
        /** @var User $user */
        $user   = $request->user();
        $doUser = $cartoes->doUsuario($user, $cartao, 'view');
        $final  = null;

        if ($request->finalId() !== null) {
            $final = CartaoFinal::query()->where('cartao_id', $doUser->id)->find($request->finalId());

            if ($final === null) {
                throw new FinalDeOutroCartaoException();
            }
        }

        return new FaturaDoCartaoResource($action->execute($user, $doUser, $request->competencia(), $final));
    }
}
