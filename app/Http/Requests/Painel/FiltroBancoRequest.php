<?php

namespace App\Http\Requests\Painel;

use App\Exceptions\Domain\BancoNaoEncontradoException;
use App\Models\Banco;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Filtro opcional por banco, compartilhado pelos endpoints do painel.
 * Formato inválido → 422; slug que não existe → 404 (BancoNaoEncontradoException).
 */
class FiltroBancoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'banco' => ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9-]+$/'],
        ];
    }

    /** Slug do banco filtrado, ou null para "todos". */
    public function bancoSlug(): ?string
    {
        $slug = $this->validated('banco');

        return is_string($slug) ? $slug : null;
    }

    /** Id do banco filtrado, ou null para "todos". Lança 404 se o slug não existir. */
    public function bancoId(): ?int
    {
        $slug = $this->bancoSlug();

        if ($slug === null) {
            return null;
        }

        $id = Banco::query()->where('slug', $slug)->value('id');

        if ($id === null) {
            throw new BancoNaoEncontradoException();
        }

        return (int) $id;
    }
}
