<?php

namespace App\Http\Controllers\Api\V1\Banco;

use App\Http\Controllers\Controller;
use App\Http\Resources\BancoResource;
use App\Models\Banco;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class IndexController extends Controller
{
    /**
     * Lista todos os bancos (lista global, igual para todos os usuários), em ordem alfabética.
     */
    public function __invoke(): AnonymousResourceCollection
    {
        return BancoResource::collection(Banco::query()->orderBy('nome')->get());
    }
}
