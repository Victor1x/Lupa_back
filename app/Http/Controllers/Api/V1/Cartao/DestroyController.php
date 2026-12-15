<?php

namespace App\Http\Controllers\Api\V1\Cartao;

use App\Actions\Cartao\ExcluirCartaoAction;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\CartaoService;
use Illuminate\Http\{Request, Response};

final class DestroyController extends Controller
{
    public function __invoke(Request $request, int $cartao, CartaoService $cartoes, ExcluirCartaoAction $action): Response
    {
        /** @var User $user */
        $user = $request->user();

        $action->execute($cartoes->doUsuario($user, $cartao, 'delete'));

        return response()->noContent();
    }
}
