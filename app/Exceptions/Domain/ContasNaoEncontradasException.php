<?php

namespace App\Exceptions\Domain;

use Exception;
use Illuminate\Http\JsonResponse;

final class ContasNaoEncontradasException extends Exception
{
    public function __construct()
    {
        parent::__construct('Nenhuma conta encontrada.');
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code'    => 'CONTAS_NAO_ENCONTRADAS',
        ], 404);
    }
}
