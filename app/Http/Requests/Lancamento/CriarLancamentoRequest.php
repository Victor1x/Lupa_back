<?php

namespace App\Http\Requests\Lancamento;

final class CriarLancamentoRequest extends DadosLancamentoRequest
{
    protected function presenca(): string
    {
        return 'required';
    }

    protected function gravados(): array
    {
        return [];
    }

    protected function regraParcelas(): string
    {
        return 'nullable';
    }
}
