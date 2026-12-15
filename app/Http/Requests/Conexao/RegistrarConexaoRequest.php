<?php

namespace App\Http\Requests\Conexao;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Registra o item criado no Pluggy Connect. O dono é conferido na Pluggy, na action. */
final class RegistrarConexaoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'item_id' => ['required', 'string', 'uuid', Rule::unique('conexoes', 'pluggy_item_id')],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'item_id.unique' => 'Esta conexão já está registrada.',
        ];
    }

    public function itemId(): string
    {
        return $this->string('item_id')->lower()->toString();
    }
}
