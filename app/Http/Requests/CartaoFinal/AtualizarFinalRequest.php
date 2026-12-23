<?php

namespace App\Http\Requests\CartaoFinal;

use App\DTOs\Cartao\CartaoFinalData;
use App\Models\{Cartao, CartaoFinal, Categoria, User};
use App\Services\CartaoService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Muda o apelido e/ou se o número é virtual. Os 4 dígitos não mudam. */
final class AtualizarFinalRequest extends FormRequest
{
    private ?Cartao $cartao = null;

    private ?CartaoFinal $final = null;

    public function authorize(): bool
    {
        return true;
    }

    /** Cartão de outro usuário → 404; número que não é desse cartão → 404. */
    protected function prepareForValidation(): void
    {
        /** @var User $user */
        $user    = $this->user();
        $cartoes = app(CartaoService::class);

        $this->cartao = $cartoes->doUsuario($user, (int) $this->route('cartao'), 'update');
        $this->final  = $cartoes->finalDoCartao($this->cartao, (int) $this->route('final'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'final'     => ['prohibited'],
            'virtual'   => ['sometimes', 'boolean'],
            'apelido'   => ['sometimes', 'nullable', 'string', 'max:40'],
            'categoria' => ['sometimes', 'nullable', 'string', Rule::exists('categorias', 'slug')],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'final.prohibited' => 'Os 4 dígitos não mudam: apague e cadastre outro número.',
            'categoria.exists' => 'Essa categoria não existe.',
        ];
    }

    public function cartao(): Cartao
    {
        return $this->cartao ?? throw new \LogicException('O cartão só existe depois da validação.');
    }

    public function final(): CartaoFinal
    {
        return $this->final ?? throw new \LogicException('O número só existe depois da validação.');
    }

    public function dados(): CartaoFinalData
    {
        return new CartaoFinalData(
            final: null,
            virtual: $this->has('virtual') ? $this->boolean('virtual') : null,
            apelido: $this->filled('apelido') ? $this->string('apelido')->toString() : null,
            apelidoEnviado: $this->has('apelido'),
            categoriaId: $this->filled('categoria') ? Categoria::query()->where('slug', $this->string('categoria')->toString())->value('id') : null,
            categoriaEnviada: $this->has('categoria'),
        );
    }
}
