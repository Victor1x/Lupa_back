<?php

namespace App\Http\Controllers\Api\V1\Divida;

use App\Actions\Divida\AtualizarDividaAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Divida\AtualizarDividaRequest;
use App\Http\Resources\DividaResource;

final class UpdateController extends Controller
{
    public function __invoke(AtualizarDividaRequest $request, AtualizarDividaAction $action): DividaResource
    {
        return new DividaResource($action->execute($request->divida(), $request->dados()));
    }
}
