<?php

namespace App\Http\Controllers\Api\V1\Banco;

use App\Exceptions\Domain\BancosNaoEncontradosException;
use App\Http\Controllers\Controller;
use App\Http\Resources\BancoResource;
use App\Models\Banco;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class IndexController extends Controller
{
    /**
     * Lista todos os bancos (lista global, igual para todos os usuários), em ordem alfabética.
     * Sem nenhum banco cadastrado, responde 404.
     */
    public function __invoke(): AnonymousResourceCollection
    {
        $bancos = Banco::query()->orderBy('nome')->get();

        if ($bancos->isEmpty()) {
            throw new BancosNaoEncontradosException();
        }

        return BancoResource::collection($bancos);
    }
}
