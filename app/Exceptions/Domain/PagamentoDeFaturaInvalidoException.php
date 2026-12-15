<?php

namespace App\Exceptions\Domain;

use Exception;
use Illuminate\Http\JsonResponse;

final class PagamentoDeFaturaInvalidoException extends Exception
{
    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code'    => 'PAGAMENTO_DE_FATURA_INVALIDO',
        ], 422);
    }
}
