<?php

namespace App\Exceptions\Domain;

use Exception;
use Illuminate\Http\JsonResponse;

final class CartoesNaoEncontradosException extends Exception
{
    public function __construct()
    {
        parent::__construct('Nenhuma compra no cartão neste mês.');
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code'    => 'CARTOES_NAO_ENCONTRADOS',
        ], 404);
    }
}
