<?php

namespace App\Http\Requests\Usuario;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class FiltroUsuariosRequest extends FormRequest
{
    /** Só admin lista usuários; os outros: 403. */
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('viewAny', User::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'busca'    => ['sometimes', 'string', 'min:2', 'max:50'],
            'situacao' => ['sometimes', 'in:ativos,desativados,todos'],
            'page'     => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function busca(): ?string
    {
        return $this->filled('busca') ? $this->string('busca')->toString() : null;
    }

    /** `ativos` (padrão), `desativados` ou `todos`. */
    public function situacao(): string
    {
        return $this->filled('situacao') ? $this->string('situacao')->toString() : 'ativos';
    }

    public function porPagina(): int
    {
        return $this->filled('per_page') ? $this->integer('per_page') : 20;
    }
}
