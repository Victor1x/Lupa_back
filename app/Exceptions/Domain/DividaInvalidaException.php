<?php

namespace App\Exceptions\Domain;

use Exception;
use Illuminate\Http\JsonResponse;

final class DividaInvalidaException extends Exception
{
    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code'    => 'DIVIDA_INVALIDA',
        ], 422);
    }
}
