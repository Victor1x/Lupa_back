<?php

namespace App\Http\Controllers\Api\V1\Lancamento;

use App\Http\Controllers\Controller;
use App\Http\Resources\LancamentoResource;
use App\Models\User;
use App\Services\LancamentoService;
use Illuminate\Http\Request;

final class ShowController extends Controller
{
    public function __invoke(Request $request, int $lancamento, LancamentoService $lancamentos): LancamentoResource
    {
        /** @var User $user */
        $user = $request->user();

        return new LancamentoResource($lancamentos->doUsuario($user, $lancamento, 'view'));
    }
}
