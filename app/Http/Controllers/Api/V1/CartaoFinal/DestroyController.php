<?php

namespace App\Http\Controllers\Api\V1\CartaoFinal;

use App\Actions\CartaoFinal\ExcluirFinalAction;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\CartaoService;
use Illuminate\Http\{Request, Response};

final class DestroyController extends Controller
{
    public function __invoke(Request $request, int $cartao, int $final, CartaoService $cartoes, ExcluirFinalAction $action): Response
    {
        /** @var User $user */
        $user   = $request->user();
        $doDono = $cartoes->doUsuario($user, $cartao, 'update');

        $action->execute($cartoes->finalDoCartao($doDono, $final));

        return response()->noContent();
    }
}
