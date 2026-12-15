<?php

namespace App\Exceptions\Domain;

use Exception;
use Illuminate\Http\JsonResponse;

/** Número que não existe ou não é do cartão da rota: 404. */
final class CartaoFinalNaoEncontradoException extends Exception
{
    public function __construct()
    {
        parent::__construct('Número do cartão não encontrado.');
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code'    => 'CARTAO_FINAL_NAO_ENCONTRADO',
        ], 404);
    }
}
