<?php

namespace App\Http\Requests\Conexao;

use App\Models\Banco;
use Illuminate\Foundation\Http\FormRequest;

/** Escolher à mão o banco do Lupa de uma conexão (12.7, item d). */
final class AtualizarConexaoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'banco' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9-]+$/', 'exists:bancos,slug'],
        ];
    }

    public function banco(): Banco
    {
        return Banco::query()->where('slug', $this->string('banco')->toString())->firstOrFail();
    }
}
