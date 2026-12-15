<?php

namespace App\Http\Controllers\Api\V1\CartaoFinal;

use App\Actions\CartaoFinal\CriarFinalAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\CartaoFinal\CriarFinalRequest;
use App\Http\Resources\CartaoResource;
use App\Services\CartaoService;
use Illuminate\Http\JsonResponse;

final class StoreController extends Controller
{
    /** Responde o cartão inteiro, já com o número novo. */
    public function __invoke(CriarFinalRequest $request, CriarFinalAction $action, CartaoService $cartoes): JsonResponse
    {
        $action->execute($request->cartao(), $request->dados());

        return (new CartaoResource($cartoes->paraResposta($request->cartao())))
            ->response()
            ->setStatusCode(201);
    }
}
