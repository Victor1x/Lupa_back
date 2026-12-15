<?php

namespace App\Http\Requests\Divida;

use App\Models\Divida;
use App\Services\DividaService;

/**
 * PATCH: só os campos enviados. A dívida é buscada antes da validação:
 * não existe, apagada ou de outro usuário → 404 (e não 422).
 */
final class AtualizarDividaRequest extends DadosDividaRequest
{
    private ?Divida $divida = null;

    protected function prepareForValidation(): void
    {
        $this->divida = app(DividaService::class)->doUsuario(
            $this->usuario(),
            (int) $this->route('divida'),
            'update',
        );
    }

    public function divida(): Divida
    {
        return $this->divida ?? throw new \LogicException('A dívida só existe depois da validação.');
    }

    protected function daPluggy(): bool
    {
        return $this->divida()->daPluggy();
    }

    protected function presenca(): string
    {
        return 'sometimes';
    }

    protected function idAtual(): ?int
    {
        return $this->divida?->id;
    }

    protected function valoresGravados(): array
    {
        $divida = $this->divida();

        return [
            'total'              => $divida->total,
            'restante'           => $divida->restante,
            'parcelas_restantes' => $divida->parcelas_restantes,
        ];
    }
}
