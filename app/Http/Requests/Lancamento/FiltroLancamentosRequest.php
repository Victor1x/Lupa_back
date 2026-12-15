<?php

namespace App\Http\Requests\Lancamento;

use App\Enums\Natureza;
use App\Exceptions\Domain\CartaoNaoEncontradoException;
use App\Http\Requests\Painel\FiltroBancoRequest;
use App\Models\{Cartao, Categoria, User};
use Illuminate\Validation\Rule;

/**
 * Filtros da lista de lançamentos: banco (regras da 5.2), mês (competência), natureza,
 * cartão, categoria (ou `sem`), busca na descrição e paginação.
 */
final class FiltroLancamentosRequest extends FiltroBancoRequest
{
    public const int POR_PAGINA = 20;

    public const int MAXIMO_POR_PAGINA = 100;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'mes'       => ['nullable', 'date_format:Y-m'],
            'natureza'  => ['nullable', Rule::enum(Natureza::class)],
            'cartao'    => ['nullable', 'integer', 'min:1'],
            'categoria' => ['nullable', 'string', Rule::in(['sem', ...Categoria::query()->pluck('slug')->all()])],
            'busca'     => ['nullable', 'string', 'min:2', 'max:50'],
            'page'      => ['nullable', 'integer', 'min:1'],
            'per_page'  => ['nullable', 'integer', 'min:1', 'max:' . self::MAXIMO_POR_PAGINA],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'categoria.in' => 'Categoria desconhecida (use o slug de uma categoria ou "sem").',
        ];
    }

    public function mes(): ?string
    {
        return $this->filled('mes') ? $this->string('mes')->toString() : null;
    }

    public function natureza(): ?Natureza
    {
        return $this->enum('natureza', Natureza::class);
    }

    /** Id do cartão filtrado; cartão que não existe ou não é do usuário → 404. */
    public function cartaoId(): ?int
    {
        if (!$this->filled('cartao')) {
            return null;
        }

        /** @var User $user */
        $user = $this->user();

        $existe = Cartao::query()->whereKey($this->integer('cartao'))->where('user_id', $user->id)->exists();

        if (!$existe) {
            throw new CartaoNaoEncontradoException();
        }

        return $this->integer('cartao');
    }

    /** Slug da categoria, `sem` (sem categoria) ou null (todas). */
    public function categoria(): ?string
    {
        return $this->filled('categoria') ? $this->string('categoria')->toString() : null;
    }

    public function busca(): ?string
    {
        return $this->filled('busca') ? $this->string('busca')->trim()->toString() : null;
    }

    public function porPagina(): int
    {
        return $this->filled('per_page') ? $this->integer('per_page') : self::POR_PAGINA;
    }
}
