<?php

namespace App\Http\Controllers\Api\V1\Lancamento;

use App\Actions\Lancamento\ExcluirLancamentoAction;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\LancamentoService;
use Illuminate\Http\{Request, Response};

final class DestroyController extends Controller
{
    public function __invoke(Request $request, int $lancamento, LancamentoService $lancamentos, ExcluirLancamentoAction $action): Response
    {
        /** @var User $user */
        $user = $request->user();

        $action->execute($lancamentos->doUsuario($user, $lancamento, 'delete'));

        return response()->noContent();
    }
}
