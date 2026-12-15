<?php

namespace App\Exceptions\Domain;

use Exception;
use Illuminate\Http\JsonResponse;

/** Parcela não é editada nem apagada sozinha: a compra inteira fica em /v1/parcelamentos/{id}. */
final class UseParcelamentoException extends Exception
{
    public function __construct(public readonly string $parcelamento)
    {
        parent::__construct("Esta é uma parcela: edite ou apague a compra em /v1/parcelamentos/{$parcelamento}.");
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message'      => $this->getMessage(),
            'code'         => 'USE_PARCELAMENTO',
            'parcelamento' => $this->parcelamento,
        ], 422);
    }
}
