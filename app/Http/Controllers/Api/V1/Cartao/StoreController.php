<?php

namespace App\Http\Controllers\Api\V1\Cartao;

use App\Actions\Cartao\CriarCartaoAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Cartao\CriarCartaoRequest;
use App\Http\Resources\CartaoResource;
use App\Models\User;
use App\Services\CartaoService;
use Illuminate\Http\JsonResponse;

final class StoreController extends Controller
{
    public function __invoke(CriarCartaoRequest $request, CriarCartaoAction $action, CartaoService $cartoes): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return (new CartaoResource($cartoes->paraResposta($action->execute($user, $request->dados()))))
            ->response()
            ->setStatusCode(201);
    }
}
