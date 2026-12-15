<?php

namespace App\Http\Requests\Divida;

use App\Http\Requests\Painel\FiltroBancoRequest;

/**
 * Filtros da lista de dívidas: banco (regras da 5.2), situação e paginação.
 */
final class FiltroDividasRequest extends FiltroBancoRequest
{
    public const int POR_PAGINA = 20;

    public const int MAXIMO_POR_PAGINA = 100;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'situacao' => ['nullable', 'string', 'in:abertas,quitadas,todas'],
            'page'     => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:' . self::MAXIMO_POR_PAGINA],
        ];
    }

    /** `abertas`, `quitadas` ou `todas` (padrão). */
    public function situacao(): string
    {
        return $this->string('situacao', 'todas')->toString() ?: 'todas';
    }

    public function porPagina(): int
    {
        return $this->filled('per_page') ? $this->integer('per_page') : self::POR_PAGINA;
    }
}
