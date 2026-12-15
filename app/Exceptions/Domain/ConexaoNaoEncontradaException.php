<?php

namespace App\Exceptions\Domain;

use Exception;
use Illuminate\Http\JsonResponse;

final class ConexaoNaoEncontradaException extends Exception
{
    public function __construct()
    {
        parent::__construct('Conexão não encontrada.');
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code'    => 'CONEXAO_NAO_ENCONTRADA',
        ], 404);
    }
}
