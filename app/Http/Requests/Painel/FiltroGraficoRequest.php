<?php

namespace App\Http\Requests\Painel;

use App\Enums\FiltroGrafico;
use Illuminate\Validation\Rule;

/**
 * Filtro de banco e mês (da 5.3) + o filtro do gráfico. Filtro fora da lista → 422.
 */
final class FiltroGraficoRequest extends FiltroPainelRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'filtro' => ['nullable', Rule::enum(FiltroGrafico::class)],
        ];
    }

    /** Filtro pedido, ou `gastos`. */
    public function filtro(): FiltroGrafico
    {
        $filtro = $this->validated('filtro');

        return is_string($filtro) ? FiltroGrafico::from($filtro) : FiltroGrafico::Gastos;
    }
}
