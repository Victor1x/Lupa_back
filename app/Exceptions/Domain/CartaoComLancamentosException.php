<?php

namespace App\Exceptions\Domain;

use Exception;
use Illuminate\Http\JsonResponse;

/** Cartão com lançamentos (compras ou pagamentos da fatura dele) não pode ser apagado: 409. */
final class CartaoComLancamentosException extends Exception
{
    public function __construct(public readonly int $lancamentos)
    {
        parent::__construct($lancamentos === 1
            ? 'Este cartão tem 1 lançamento. Apague-o ou mude-o de cartão antes.'
            : "Este cartão tem {$lancamentos} lançamentos. Apague-os ou mude-os de cartão antes.");
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message'     => $this->getMessage(),
            'code'        => 'CARTAO_COM_LANCAMENTOS',
            'lancamentos' => $this->lancamentos,
        ], 409);
    }
}
