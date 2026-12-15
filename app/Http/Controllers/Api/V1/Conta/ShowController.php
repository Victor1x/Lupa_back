<?php

namespace App\Http\Controllers\Api\V1\Conta;

use App\Http\Controllers\Controller;
use App\Http\Resources\ContaResource;
use App\Models\User;
use App\Services\ContaService;
use Illuminate\Http\Request;

final class ShowController extends Controller
{
    public function __invoke(Request $request, int $conta, ContaService $contas): ContaResource
    {
        /** @var User $user */
        $user = $request->user();

        return new ContaResource($contas->doUsuario($user, $conta, 'view'));
    }
}
