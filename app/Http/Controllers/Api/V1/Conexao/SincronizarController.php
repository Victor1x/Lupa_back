<?php

namespace App\Http\Controllers\Api\V1\Conexao;

use App\Actions\Conexao\SincronizarConexaoAction;
use App\Http\Controllers\Controller;
use App\Http\Resources\ConexaoResource;
use App\Models\User;
use App\Services\ConexaoService;
use Illuminate\Http\{JsonResponse, Request};

final class SincronizarController extends Controller
{
    /** Sincronização à mão: a Pluggy atualiza em segundo plano, então a resposta é 202. */
    public function __invoke(Request $request, int $conexao, ConexaoService $conexoes, SincronizarConexaoAction $action): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return (new ConexaoResource($action->execute($conexoes->doUsuario($user, $conexao, 'update'))))
            ->response()
            ->setStatusCode(202);
    }
}
