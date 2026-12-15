<?php

namespace App\Http\Requests\Lancamento;

use App\Exceptions\Domain\UseParcelamentoException;
use App\Models\Lancamento;
use App\Services\LancamentoService;

/**
 * PATCH: só os campos enviados. O lançamento é buscado antes da validação:
 * não existe, apagado ou de outro usuário → 404; parcela → 422 USE_PARCELAMENTO.
 */
final class AtualizarLancamentoRequest extends DadosLancamentoRequest
{
    private ?Lancamento $lancamento = null;

    protected function prepareForValidation(): void
    {
        $lancamento = app(LancamentoService::class)->doUsuario($this->usuario(), (int) $this->route('lancamento'), 'update');

        if ($lancamento->parcelamento !== null) {
            throw new UseParcelamentoException($lancamento->parcelamento);
        }

        $this->lancamento = $lancamento;
    }

    public function lancamento(): Lancamento
    {
        return $this->lancamento ?? throw new \LogicException('O lançamento só existe depois da validação.');
    }

    protected function daPluggy(): bool
    {
        return $this->lancamento()->daPluggy();
    }

    protected function presenca(): string
    {
        return 'sometimes';
    }

    protected function regraParcelas(): string
    {
        return 'prohibited';
    }

    protected function gravados(): array
    {
        $lancamento = $this->lancamento();

        return [
            'data'               => $lancamento->data->toDateString(),
            'hora'               => $lancamento->hora,
            'descricao'          => $lancamento->descricao,
            'valor'              => $lancamento->valor,
            'natureza'           => $lancamento->natureza->value,
            'meio'               => $lancamento->meio->value,
            'banco_id'           => $lancamento->banco_id,
            'cartao_id'          => $lancamento->cartao_id,
            'cartao_final_id'    => $lancamento->cartao_final_id,
            'categoria_id'       => $lancamento->categoria_id,
            'fatura_cartao_id'   => $lancamento->fatura_cartao_id,
            'fatura_competencia' => $lancamento->fatura_competencia,
        ];
    }
}
