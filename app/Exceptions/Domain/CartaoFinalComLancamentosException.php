<?php

namespace App\Exceptions\Domain;

use Exception;
use Illuminate\Http\JsonResponse;

/** Número usado em compras não pode ser apagado: 409. */
final class CartaoFinalComLancamentosException extends Exception
{
    public function __construct(public readonly int $lancamentos)
    {
        parent::__construct($lancamentos === 1
            ? 'Este número tem 1 compra. Apague-a ou troque o número dela antes.'
            : "Este número tem {$lancamentos} compras. Apague-as ou troque o número delas antes.");
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message'     => $this->getMessage(),
            'code'        => 'CARTAO_FINAL_COM_LANCAMENTOS',
            'lancamentos' => $this->lancamentos,
        ], 409);
    }
}
