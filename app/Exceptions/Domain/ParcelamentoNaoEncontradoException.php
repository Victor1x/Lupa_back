<?php

namespace App\Exceptions\Domain;

use Exception;
use Illuminate\Http\JsonResponse;

/** Compra parcelada que não existe, foi apagada ou é de outro usuário: sempre 404. */
final class ParcelamentoNaoEncontradoException extends Exception
{
    public function __construct()
    {
        parent::__construct('Compra parcelada não encontrada.');
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code'    => 'PARCELAMENTO_NAO_ENCONTRADO',
        ], 404);
    }
}
