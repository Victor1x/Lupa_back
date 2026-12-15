<?php

namespace App\Http\Controllers\Api\V1\Usuario;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\UsuarioService;
use Illuminate\Http\Request;

final class ShowController extends Controller
{
    public function __invoke(Request $request, int $usuario, UsuarioService $usuarios): UserResource
    {
        /** @var User $admin */
        $admin = $request->user();

        return new UserResource($usuarios->paraAdmin($admin, $usuario, 'view'));
    }
}
