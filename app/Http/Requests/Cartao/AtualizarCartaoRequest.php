<?php

namespace App\Http\Requests\Cartao;

use App\Models\Cartao;
use App\Services\CartaoService;

final class AtualizarCartaoRequest extends DadosCartaoRequest
{
    private ?Cartao $cartao = null;

    /** Busca o cartão antes de validar: de outro usuário ou inexistente → 404. */
    protected function prepareForValidation(): void
    {
        $this->cartao = app(CartaoService::class)->doUsuario($this->usuario(), (int) $this->route('cartao'), 'update');
    }

    public function cartao(): Cartao
    {
        return $this->cartao ?? throw new \LogicException('O cartão só existe depois da validação.');
    }

    protected function cartaoAtual(): ?Cartao
    {
        return $this->cartao;
    }
}
