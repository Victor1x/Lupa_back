<?php

namespace App\Http\Controllers\Api\V1\Conta;

use App\Actions\Conta\AtualizarContaAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Conta\AtualizarContaRequest;
use App\Http\Resources\ContaResource;

final class UpdateController extends Controller
{
    public function __invoke(AtualizarContaRequest $request, AtualizarContaAction $action): ContaResource
    {
        return new ContaResource($action->execute($request->conta(), $request->dados()));
    }
}
