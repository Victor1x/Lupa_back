<?php

namespace App\Exceptions\Domain;

use Exception;
use Illuminate\Http\JsonResponse;

/**
 * O lançamento diz um cartão e um número que pertence a outro cartão.
 */
final class FinalDeOutroCartaoException extends Exception
{
    public function __construct()
    {
        parent::__construct('Este número não é deste cartão.');
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code'    => 'FINAL_DE_OUTRO_CARTAO',
        ], 422);
    }
}
