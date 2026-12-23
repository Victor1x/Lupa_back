<?php

namespace App\Http\Requests\Cartao;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Qual fatura do cartão (AAAA-MM; padrão: o mês atual) e, opcional, só um número dele.
 */
final class FaturaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'competencia' => ['nullable', 'date_format:Y-m'],
            'final'       => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function competencia(): string
    {
        $competencia = $this->validated('competencia');

        return is_string($competencia)
            ? $competencia
            : now((string) config('app.timezone_negocio'))->format('Y-m');
    }

    public function finalId(): ?int
    {
        return $this->filled('final') ? $this->integer('final') : null;
    }
}
