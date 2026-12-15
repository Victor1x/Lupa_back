<?php

namespace App\Http\Controllers\Api\V1\Lancamento;

use App\Actions\Lancamento\AtualizarLancamentoAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Lancamento\AtualizarLancamentoRequest;
use App\Http\Resources\LancamentoResource;

final class UpdateController extends Controller
{
    public function __invoke(AtualizarLancamentoRequest $request, AtualizarLancamentoAction $action): LancamentoResource
    {
        return new LancamentoResource($action->execute($request->lancamento(), $request->dados()));
    }
}
