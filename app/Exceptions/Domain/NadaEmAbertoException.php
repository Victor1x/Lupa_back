<?php

namespace App\Exceptions\Domain;

use Exception;
use Illuminate\Http\JsonResponse;

final class NadaEmAbertoException extends Exception
{
    public function __construct()
    {
        parent::__construct('Nada em aberto.');
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code'    => 'NADA_EM_ABERTO',
        ], 404);
    }
}
