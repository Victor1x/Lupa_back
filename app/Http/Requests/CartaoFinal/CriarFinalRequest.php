<?php

namespace App\Http\Requests\CartaoFinal;

use App\DTOs\Cartao\CartaoFinalData;
use App\Models\{Cartao, User};
use App\Services\CartaoService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\{Rule, Validator};

final class CriarFinalRequest extends FormRequest
{
    /** Máximo de números por cartão (decisão 8). */
    public const int MAXIMO = 20;

    private ?Cartao $cartao = null;

    public function authorize(): bool
    {
        return true;
    }

    /** Busca o cartão antes de validar: de outro usuário ou inexistente → 404. */
    protected function prepareForValidation(): void
    {
        /** @var User $user */
        $user         = $this->user();
        $this->cartao = app(CartaoService::class)->doUsuario($user, (int) $this->route('cartao'), 'update');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'final'   => ['required', 'string', 'regex:/^\d{4}$/', Rule::unique('cartao_finais', 'final')->where('cartao_id', $this->cartao()->id)],
            'virtual' => ['sometimes', 'boolean'],
            'apelido' => ['nullable', 'string', 'max:40'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'final.regex'  => 'O número do cartão precisa ter 4 dígitos.',
            'final.unique' => 'Este cartão já tem este número.',
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isEmpty() && $this->cartao()->finais()->count() >= self::MAXIMO) {
                $validator->errors()->add('final', 'Um cartão pode ter até 20 números.');
            }
        }];
    }

    public function cartao(): Cartao
    {
        return $this->cartao ?? throw new \LogicException('O cartão só existe depois da validação.');
    }

    public function dados(): CartaoFinalData
    {
        return new CartaoFinalData(
            final: $this->string('final')->toString(),
            virtual: $this->boolean('virtual'),
            apelido: $this->filled('apelido') ? $this->string('apelido')->toString() : null,
            apelidoEnviado: true,
        );
    }
}
