<?php

namespace App\Exceptions\Domain;

use Exception;
use Illuminate\Http\JsonResponse;

final class ConexaoPrecisaReconectarException extends Exception
{
    public function __construct()
    {
        parent::__construct('Esta conexão precisa ser refeita: entre de novo no banco pelo botão Conectar.');
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code'    => 'CONEXAO_PRECISA_RECONECTAR',
        ], 409);
    }
}
