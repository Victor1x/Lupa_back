<?php

namespace App\Exceptions\Domain;

use Exception;
use Illuminate\Http\JsonResponse;

/** Filtro por um cartão que não existe ou não é do usuário. */
final class CartaoNaoEncontradoException extends Exception
{
    public function __construct()
    {
        parent::__construct('Cartão não encontrado.');
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code'    => 'CARTAO_NAO_ENCONTRADO',
        ], 404);
    }
}
