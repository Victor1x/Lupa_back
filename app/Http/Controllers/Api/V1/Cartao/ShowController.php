<?php

namespace App\Http\Controllers\Api\V1\Cartao;

use App\Http\Controllers\Controller;
use App\Http\Resources\CartaoResource;
use App\Models\User;
use App\Services\CartaoService;
use Illuminate\Http\Request;

final class ShowController extends Controller
{
    public function __invoke(Request $request, int $cartao, CartaoService $cartoes): CartaoResource
    {
        /** @var User $user */
        $user = $request->user();

        return new CartaoResource($cartoes->paraResposta($cartoes->doUsuario($user, $cartao, 'view')));
    }
}
