<?php

namespace App\Exceptions\Domain;

use Exception;
use Illuminate\Http\JsonResponse;

final class LancamentosNaoEncontradosException extends Exception
{
    public function __construct()
    {
        parent::__construct('Nenhum lançamento encontrado.');
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code'    => 'LANCAMENTOS_NAO_ENCONTRADOS',
        ], 404);
    }
}
