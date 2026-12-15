<?php

namespace App\Http\Controllers\Api\V1\Conexao;

use App\Http\Controllers\Controller;
use App\Http\Resources\ConexaoResource;
use App\Models\User;
use App\Services\ConexaoService;
use Illuminate\Http\Request;

final class ShowController extends Controller
{
    public function __invoke(Request $request, int $conexao, ConexaoService $conexoes): ConexaoResource
    {
        /** @var User $user */
        $user = $request->user();

        return new ConexaoResource($conexoes->doUsuario($user, $conexao, 'view'));
    }
}
