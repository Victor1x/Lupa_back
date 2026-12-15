<?php

namespace App\Exceptions\Domain;

use Exception;
use Illuminate\Http\JsonResponse;

final class BancosNaoEncontradosException extends Exception
{
    public function __construct()
    {
        parent::__construct('Nenhum banco cadastrado.');
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code'    => 'BANCOS_NAO_ENCONTRADOS',
        ], 404);
    }
}
