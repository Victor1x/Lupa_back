<?php

namespace App\Http\Controllers\Api\V1\Cartao;

use App\Http\Controllers\Controller;
use App\Http\Resources\CartaoResource;
use App\Models\{Cartao, User};
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class IndexController extends Controller
{
    /** Os cartões do usuário com os números, por nome. Sem nenhum: 200 com `data: []`. */
    public function __invoke(Request $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();

        return CartaoResource::collection(
            Cartao::query()->where('user_id', $user->id)->with(['banco', 'finais.categoria'])->orderBy('nome')->orderBy('id')->get(),
        );
    }
}
