<?php

namespace App\Http\Requests\Divida;

final class CriarDividaRequest extends DadosDividaRequest
{
    protected function presenca(): string
    {
        return 'required';
    }

    protected function idAtual(): ?int
    {
        return null;
    }

    protected function valoresGravados(): array
    {
        return [];
    }
}
