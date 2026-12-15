<?php

namespace App\Exceptions\Domain;

use Exception;
use Illuminate\Http\JsonResponse;

/** Conta que não existe, foi apagada ou é de outro usuário: sempre 404 (não revela que existe). */
final class ContaNaoEncontradaException extends Exception
{
    public function __construct()
    {
        parent::__construct('Conta não encontrada.');
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code'    => 'CONTA_NAO_ENCONTRADA',
        ], 404);
    }
}
