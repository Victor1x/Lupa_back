<?php

namespace App\Http\Controllers\Api\V1\Conexao;

use App\Http\Controllers\Controller;
use App\Http\Resources\ConexaoResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class IndexController extends Controller
{
    /** As conexões do usuário, pelo nome do banco. Sem nenhuma: 200 com `data: []`. */
    public function __invoke(Request $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();

        return ConexaoResource::collection(
            $user->conexoes()->with('banco')->orderBy('conector_nome')->orderBy('id')->get(),
        );
    }
}
