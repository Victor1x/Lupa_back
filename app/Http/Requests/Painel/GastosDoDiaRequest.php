<?php

namespace App\Http\Requests\Painel;

/**
 * Filtros do gráfico + o dia clicado (obrigatório, AAAA-MM-DD).
 */
final class GastosDoDiaRequest extends FiltroGraficoRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'dia' => ['required', 'date_format:Y-m-d'],
        ];
    }

    public function dia(): string
    {
        return (string) $this->validated('dia');
    }
}
