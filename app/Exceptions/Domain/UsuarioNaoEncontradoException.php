<?php

namespace App\Exceptions\Domain;

use Exception;
use Illuminate\Http\JsonResponse;

final class UsuarioNaoEncontradoException extends Exception
{
    public function __construct()
    {
        parent::__construct('Usuário não encontrado.');
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code'    => 'USUARIO_NAO_ENCONTRADO',
        ], 404);
    }
}
