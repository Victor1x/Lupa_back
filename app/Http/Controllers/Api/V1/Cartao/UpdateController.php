<?php

namespace App\Http\Controllers\Api\V1\Cartao;

use App\Actions\Cartao\AtualizarCartaoAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Cartao\AtualizarCartaoRequest;
use App\Http\Resources\CartaoResource;
use App\Services\CartaoService;

final class UpdateController extends Controller
{
    /** Com o fechamento mudado, a resposta traz `meta.recalculados`. */
    public function __invoke(AtualizarCartaoRequest $request, AtualizarCartaoAction $action, CartaoService $cartoes): CartaoResource
    {
        $cartao       = $request->cartao();
        $recalculados = $action->execute($cartao, $request->dados());
        $resposta     = new CartaoResource($cartoes->paraResposta($cartao));

        return $recalculados === null
            ? $resposta
            : $resposta->additional(['meta' => ['recalculados' => $recalculados]]);
    }
}
