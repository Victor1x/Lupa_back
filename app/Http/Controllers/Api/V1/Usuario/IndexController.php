<?php

namespace App\Http\Controllers\Api\V1\Usuario;

use App\Actions\Usuario\ListarUsuariosAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Usuario\FiltroUsuariosRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class IndexController extends Controller
{
    /** Lista paginada dos usuários, por nome (só admin). Sem nenhum: 200 com `data: []`. */
    public function __invoke(FiltroUsuariosRequest $request, ListarUsuariosAction $action): AnonymousResourceCollection
    {
        return UserResource::collection($action->execute($request->busca(), $request->situacao(), $request->porPagina()));
    }
}
