<?php

namespace App\Http\Controllers\Api\V1\Categoria;

use App\Exceptions\Domain\CategoriasNaoEncontradasException;
use App\Http\Controllers\Controller;
use App\Http\Resources\CategoriaResource;
use App\Models\Categoria;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class IndexController extends Controller
{
    /** As categorias (lista fixa, igual para todos), por nome. Sem nenhuma, 404. */
    public function __invoke(): AnonymousResourceCollection
    {
        $categorias = Categoria::query()->orderBy('nome')->get();

        if ($categorias->isEmpty()) {
            throw new CategoriasNaoEncontradasException();
        }

        return CategoriaResource::collection($categorias);
    }
}
