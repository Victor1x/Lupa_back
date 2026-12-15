<?php

namespace App\Http\Requests\Usuario;

use App\DTOs\Usuario\AtualizarUsuarioData;
use App\Enums\Papel;
use App\Models\User;
use App\Services\UsuarioService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\{Rule, Validator};
use Illuminate\Validation\Rules\Password;

/** O admin muda nome, papel, ativo e define senha nova. O username não muda. */
final class AtualizarUsuarioRequest extends FormRequest
{
    private ?User $usuario = null;

    public function authorize(): bool
    {
        return true;
    }

    /** Não admin → 403; usuário que não existe → 404. */
    protected function prepareForValidation(): void
    {
        $this->usuario = app(UsuarioService::class)->paraAdmin($this->admin(), (int) $this->route('usuario'), 'update');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name'     => ['sometimes', 'string', 'min:1', 'max:150'],
            'papel'    => ['sometimes', Rule::enum(Papel::class)],
            'ativo'    => ['sometimes', 'boolean'],
            'password' => ['sometimes', 'confirmed', Password::defaults()],
            'username' => ['prohibited'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'username.prohibited' => 'O usuário (login) não muda.',
        ];
    }

    /**
     * Proteções do admin: não se desativa e não tira o próprio papel de admin.
     * Como quem edita é sempre um admin ativo, isso também garante que nunca fica sem admin ativo.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || $this->usuario()->isNot($this->admin())) {
                return;
            }

            if ($this->has('ativo') && !$this->boolean('ativo')) {
                $validator->errors()->add('ativo', 'Você não pode desativar a si mesmo.');
            }

            if ($this->has('papel') && $this->enum('papel', Papel::class) !== Papel::Admin) {
                $validator->errors()->add('papel', 'Você não pode tirar o seu próprio papel de administrador.');
            }
        }];
    }

    public function usuario(): User
    {
        return $this->usuario ?? throw new \LogicException('O usuário só existe depois da validação.');
    }

    public function dados(): AtualizarUsuarioData
    {
        return new AtualizarUsuarioData(
            name: $this->has('name') ? $this->string('name')->toString() : null,
            papel: $this->has('papel') ? $this->enum('papel', Papel::class) : null,
            ativo: $this->has('ativo') ? $this->boolean('ativo') : null,
            password: $this->has('password') ? $this->string('password')->toString() : null,
        );
    }

    private function admin(): User
    {
        /** @var User $user */
        $user = $this->user();

        return $user;
    }
}
