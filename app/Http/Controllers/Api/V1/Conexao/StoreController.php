<?php

namespace App\Http\Controllers\Api\V1\Conexao;

use App\Actions\Conexao\RegistrarConexaoAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Conexao\RegistrarConexaoRequest;
use App\Http\Resources\ConexaoResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;

final class StoreController extends Controller
{
    public function __invoke(RegistrarConexaoRequest $request, RegistrarConexaoAction $action): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return (new ConexaoResource($action->execute($user, $request->itemId())))
            ->response()
            ->setStatusCode(201);
    }
}
