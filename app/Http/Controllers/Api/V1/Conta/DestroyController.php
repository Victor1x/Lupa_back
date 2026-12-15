<?php

namespace App\Http\Controllers\Api\V1\Conta;

use App\Actions\Conta\ExcluirContaAction;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ContaService;
use Illuminate\Http\{Request, Response};

final class DestroyController extends Controller
{
    public function __invoke(Request $request, int $conta, ContaService $contas, ExcluirContaAction $action): Response
    {
        /** @var User $user */
        $user = $request->user();

        $action->execute($contas->doUsuario($user, $conta, 'delete'));

        return response()->noContent();
    }
}
