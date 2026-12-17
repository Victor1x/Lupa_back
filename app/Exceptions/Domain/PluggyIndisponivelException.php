<?php

namespace App\Exceptions\Domain;

use Exception;
use Illuminate\Http\JsonResponse;

final class PluggyIndisponivelException extends Exception
{
    /**
     * @param  string|null  $codigoDaPluggy  `codeDescription` que a Pluggy mandou ao recusar o pedido
     *                                       (ex.: `ITEM_IS_ALREADY_UPDATING`); null em falha de rede.
     */
    public function __construct(public readonly ?string $codigoDaPluggy = null)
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
