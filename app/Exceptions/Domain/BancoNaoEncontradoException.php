<?php

namespace App\Exceptions\Domain;

use Exception;
use Illuminate\Http\JsonResponse;

final class BancoNaoEncontradoException extends Exception
{
    public function __construct()
    {
        parent::__construct('Banco não encontrado.');
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code'    => 'BANCO_NAO_ENCONTRADO',
        ], 404);
    }
}
