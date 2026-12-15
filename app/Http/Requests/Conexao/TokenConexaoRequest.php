<?php

namespace App\Http\Requests\Conexao;

use App\Models\{Conexao, User};
use App\Services\ConexaoService;
use Illuminate\Foundation\Http\FormRequest;

/** Pede um connect token; com `conexao`, é para reconectar uma conexão existente (só a do dono). */
final class TokenConexaoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'conexao' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    /** A conexão a reconectar, ou null para uma conexão nova. */
    public function conexao(): ?Conexao
    {
        if (!$this->filled('conexao')) {
            return null;
        }

        /** @var User $user */
        $user = $this->user();

        return app(ConexaoService::class)->doUsuario($user, $this->integer('conexao'), 'update');
    }
}
