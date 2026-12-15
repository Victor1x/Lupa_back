<?php

namespace App\Exceptions\Domain;

use Exception;
use Illuminate\Http\JsonResponse;

/** Dívida que não existe, foi apagada ou é de outro usuário: sempre 404 (não revela que existe). */
final class DividaNaoEncontradaException extends Exception
{
    public function __construct()
    {
        parent::__construct('Dívida não encontrada.');
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code'    => 'DIVIDA_NAO_ENCONTRADA',
        ], 404);
    }
}
