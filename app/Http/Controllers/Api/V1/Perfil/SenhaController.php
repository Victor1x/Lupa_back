<?php

namespace App\Http\Controllers\Api\V1\Perfil;

use App\Actions\Perfil\TrocarSenhaAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Perfil\TrocarSenhaRequest;
use App\Models\User;
use Illuminate\Http\Response;

final class SenhaController extends Controller
{
    public function __invoke(TrocarSenhaRequest $request, TrocarSenhaAction $action): Response
    {
        /** @var User $user */
        $user = $request->user();

        $action->execute($user, $request->novaSenha(), $user->currentAccessToken()->getKey());

        return response()->noContent();
    }
}
