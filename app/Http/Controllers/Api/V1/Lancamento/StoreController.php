<?php

namespace App\Http\Controllers\Api\V1\Lancamento;

use App\Actions\Lancamento\CriarLancamentoAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Lancamento\CriarLancamentoRequest;
use App\Http\Resources\LancamentoResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;

final class StoreController extends Controller
{
    /** Um lançamento → `data` é o lançamento; compra parcelada → `data` é a lista de parcelas. */
    public function __invoke(CriarLancamentoRequest $request, CriarLancamentoAction $action): JsonResponse
    {
        /** @var User $user */
        $user    = $request->user();
        $dados   = $request->dados();
        $criados = $action->execute($user, $dados);

        $resposta = $dados->parcelas === null
            ? new LancamentoResource($criados[0])
            : LancamentoResource::collection($criados);

        return $resposta->response()->setStatusCode(201);
    }
}
