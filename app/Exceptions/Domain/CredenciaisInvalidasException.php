<?php

namespace App\Exceptions\Domain;

use Exception;
use Illuminate\Http\JsonResponse;

final class CredenciaisInvalidasException extends Exception
{
    public function __construct()
    {
        parent::__construct('Usuário ou senha inválidos.');
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code'    => 'CREDENCIAIS_INVALIDAS',
        ], 401);
    }
}
