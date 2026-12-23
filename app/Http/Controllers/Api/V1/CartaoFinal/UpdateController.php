<?php

namespace App\Http\Controllers\Api\V1\CartaoFinal;

use App\Actions\CartaoFinal\AtualizarFinalAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\CartaoFinal\AtualizarFinalRequest;
use App\Http\Resources\CartaoResource;
use App\Services\CartaoService;

final class UpdateController extends Controller
{
    /** Responde o cartão inteiro, com o número atualizado, e quantos gastos mudaram de categoria. */
    public function __invoke(AtualizarFinalRequest $request, AtualizarFinalAction $action, CartaoService $cartoes): CartaoResource
    {
        $recategorizados = $action->execute($request->final(), $request->dados());

        return (new CartaoResource($cartoes->paraResposta($request->cartao())))
            ->additional(['meta' => ['recategorizados' => $recategorizados]]);
    }
}
