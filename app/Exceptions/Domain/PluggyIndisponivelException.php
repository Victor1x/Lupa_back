<?php

namespace App\Exceptions\Domain;

use Exception;
use Illuminate\Http\JsonResponse;

final class PluggyIndisponivelException extends Exception
{
    public function __construct()
    {
        parent::__construct('Não foi possível falar com a Pluggy. Tente de novo em instantes.');
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code'    => 'PLUGGY_INDISPONIVEL',
        ], 503);
    }
}
