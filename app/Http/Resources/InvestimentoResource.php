<?php

namespace App\Http\Resources;

use App\Enums\OrigemDado;
use App\Models\Investimento;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property Investimento $resource */
final class InvestimentoResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $investimento = $this->resource;

        return [
            'id'                 => $investimento->id,
            'nome'               => $investimento->nome,
            'tipo'               => $investimento->tipo->value,
            'tipo_rotulo'        => $investimento->tipo->label(),
            'subtipo'            => $investimento->subtipo,
            'codigo'             => $investimento->codigo,
            'banco'              => $investimento->banco->slug,
            'saldo'              => $investimento->saldo,
            'valor_aplicado'     => $investimento->valor_aplicado,
            'rendimento'         => $investimento->rendimento,
            'disponivel_resgate' => $investimento->disponivel_resgate,
            'impostos'           => $investimento->impostos,
            'indexador'          => $investimento->indexador,
            'taxa'               => $investimento->taxa,
            'taxa_fixa_anual'    => $investimento->taxa_fixa_anual,
            'rentabilidade_12m'  => $investimento->rentabilidade_12m,
            'vencimento'         => $investimento->vencimento?->toDateString(),
            'data_aplicacao'     => $investimento->data_aplicacao?->toDateString(),
            'situacao'           => $investimento->situacao->value,
            'instituicao'        => $investimento->instituicao,
            'origem'             => OrigemDado::do($investimento->pluggy_investment_id)->value,
            'conexao_id'         => $investimento->conexao_id,
            'cotado_em'          => $investimento->cotado_em?->toDateString(),
        ];
    }
}
