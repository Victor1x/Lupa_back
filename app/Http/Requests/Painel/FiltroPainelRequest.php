<?php

namespace App\Http\Requests\Painel;

/**
 * Filtro de banco (da 5.2) + mês. Mês fora do formato AAAA-MM → 422.
 */
final class FiltroPainelRequest extends FiltroBancoRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'mes' => ['nullable', 'date_format:Y-m'],
        ];
    }

    /** Mês pedido, ou o mês atual no fuso de negócio (America/Sao_Paulo). */
    public function mes(): string
    {
        $mes = $this->validated('mes');

        return is_string($mes)
            ? $mes
            : now((string) config('app.timezone_negocio'))->format('Y-m');
    }
}
