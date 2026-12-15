<?php

namespace App\Exceptions\Domain;

use Exception;
use Illuminate\Http\JsonResponse;

/** Lançamento que não existe, foi apagado ou é de outro usuário: sempre 404. */
final class LancamentoNaoEncontradoException extends Exception
{
    public function __construct()
    {
        parent::__construct('Lançamento não encontrado.');
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code'    => 'LANCAMENTO_NAO_ENCONTRADO',
        ], 404);
    }
}
