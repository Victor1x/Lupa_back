<?php

namespace App\Exceptions\Domain;

use Exception;
use Illuminate\Http\JsonResponse;

/** Investimento que não existe, foi apagado ou é de outro usuário: sempre 404 (não revela que existe). */
final class InvestimentoNaoEncontradoException extends Exception
{
    public function __construct()
    {
        parent::__construct('Investimento não encontrado.');
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code'    => 'INVESTIMENTO_NAO_ENCONTRADO',
        ], 404);
    }
}
