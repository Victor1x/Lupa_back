<?php

namespace App\Http\Resources;

use App\DTOs\Painel\ResumoData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property ResumoData $resource */
final class ResumoResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'mes'                => $this->resource->mes,
            'banco'              => $this->resource->banco,
            'gastos'             => $this->resource->gastos,
            'gastos_cartao'      => $this->resource->gastosCartao,
            'gastos_fora_cartao' => $this->resource->gastosForaCartao,
            'transferencias'     => $this->resource->transferencias,
            'qtd_transferencias' => $this->resource->qtdTransferencias,
            'guardado'           => $this->resource->guardado,
            'faturas_pagas'      => $this->resource->faturasPagas,
            'receitas'           => $this->resource->receitas,
            'saldo_total'        => $this->resource->saldoTotal,
        ];
    }
}
