<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\CadastrarUsuarioAction;
use App\DTOs\Auth\CadastroData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\CadastrarUsuarioRequest;
use App\Http\Resources\UserResource;

final class CadastroController extends Controller
{
    public function __invoke(CadastrarUsuarioRequest $request, CadastrarUsuarioAction $action): UserResource
    {
        return new UserResource($action->execute(CadastroData::fromRequest($request)));
    }
}
