<?php

namespace App\Http\Requests\Perfil;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/** Trocar a própria senha: exige a atual; a nova segue a mesma regra do cadastro. */
final class TrocarSenhaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'senha_atual' => ['required', 'string', 'current_password:sanctum'],
            'password'    => ['required', 'confirmed', 'different:senha_atual', Password::defaults()],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'senha_atual.current_password' => 'A senha atual está incorreta.',
            'password.different'           => 'A nova senha precisa ser diferente da atual.',
        ];
    }

    public function novaSenha(): string
    {
        return $this->string('password')->toString();
    }
}
