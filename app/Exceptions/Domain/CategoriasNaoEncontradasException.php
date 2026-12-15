<?php

namespace App\Exceptions\Domain;

use Exception;
use Illuminate\Http\JsonResponse;

/** A lista fixa de categorias está vazia (seeder não rodou). */
final class CategoriasNaoEncontradasException extends Exception
{
    public function __construct()
    {
        parent::__construct('Nenhuma categoria cadastrada.');
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code'    => 'CATEGORIAS_NAO_ENCONTRADAS',
        ], 404);
    }
}
