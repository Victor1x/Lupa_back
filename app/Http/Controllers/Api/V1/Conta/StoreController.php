<?php

namespace App\Http\Controllers\Api\V1\Conta;

use App\Actions\Conta\CriarContaAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Conta\CriarContaRequest;
use App\Http\Resources\ContaResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;

final class StoreController extends Controller
{
    public function __invoke(CriarContaRequest $request, CriarContaAction $action): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return (new ContaResource($action->execute($user, $request->dados())))
            ->response()
            ->setStatusCode(201);
    }
}
