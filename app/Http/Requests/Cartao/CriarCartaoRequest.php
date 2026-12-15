<?php

namespace App\Http\Requests\Cartao;

use App\Models\Cartao;

final class CriarCartaoRequest extends DadosCartaoRequest
{
    protected function cartaoAtual(): ?Cartao
    {
        return null;
    }
}
