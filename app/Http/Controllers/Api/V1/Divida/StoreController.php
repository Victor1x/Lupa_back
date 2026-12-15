<?php

namespace App\Http\Controllers\Api\V1\Divida;

use App\Actions\Divida\CriarDividaAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Divida\CriarDividaRequest;
use App\Http\Resources\DividaResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;

final class StoreController extends Controller
{
    public function __invoke(CriarDividaRequest $request, CriarDividaAction $action): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return (new DividaResource($action->execute($user, $request->dados())))
            ->response()
            ->setStatusCode(201);
    }
}
