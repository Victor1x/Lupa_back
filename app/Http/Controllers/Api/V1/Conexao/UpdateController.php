<?php

namespace App\Http\Controllers\Api\V1\Conexao;

use App\Actions\Conexao\AtualizarConexaoAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Conexao\AtualizarConexaoRequest;
use App\Http\Resources\ConexaoResource;
use App\Models\User;
use App\Services\ConexaoService;

final class UpdateController extends Controller
{
    public function __invoke(AtualizarConexaoRequest $request, int $conexao, ConexaoService $conexoes, AtualizarConexaoAction $action): ConexaoResource
    {
        /** @var User $user */
        $user = $request->user();

        return new ConexaoResource($action->execute($conexoes->doUsuario($user, $conexao, 'update'), $request->banco()));
    }
}
