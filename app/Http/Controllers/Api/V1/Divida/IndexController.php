<?php

namespace App\Http\Controllers\Api\V1\Divida;

use App\Actions\Divida\ListarDividasAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Divida\FiltroDividasRequest;
use App\Http\Resources\DividaResource;
use App\Models\User;
use App\Services\DividaService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class IndexController extends Controller
{
    /** Lista paginada das dívidas do usuário. Sem nenhuma: 200 com `data: []`. */
    public function __invoke(FiltroDividasRequest $request, ListarDividasAction $action, DividaService $dividas): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();

        return DividaResource::collection($action->execute(
            $user,
            $request->bancoId(),
            $request->situacao(),
            $request->porPagina(),
            $dividas->hoje(),
        ));
    }
}
