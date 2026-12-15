<?php

namespace App\Http\Controllers\Api\V1\Usuario;

use App\Actions\Usuario\AtualizarUsuarioAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Usuario\AtualizarUsuarioRequest;
use App\Http\Resources\UserResource;

final class UpdateController extends Controller
{
    public function __invoke(AtualizarUsuarioRequest $request, AtualizarUsuarioAction $action): UserResource
    {
        return new UserResource($action->execute($request->usuario(), $request->dados()));
    }
}
