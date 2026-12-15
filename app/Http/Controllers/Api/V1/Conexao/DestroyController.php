<?php

namespace App\Http\Controllers\Api\V1\Conexao;

use App\Actions\Conexao\DesconectarConexaoAction;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ConexaoService;
use Illuminate\Http\{Request, Response};

final class DestroyController extends Controller
{
    public function __invoke(Request $request, int $conexao, ConexaoService $conexoes, DesconectarConexaoAction $action): Response
    {
        /** @var User $user */
        $user = $request->user();

        $action->execute($conexoes->doUsuario($user, $conexao, 'delete'));

        return response()->noContent();
    }
}
