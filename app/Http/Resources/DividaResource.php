<?php

namespace App\Http\Resources;

use App\Enums\OrigemDado;

use App\Models\Divida;
use App\Services\DividaService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property Divida $resource */
final class DividaResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $servico = app(DividaService::class);
        $divida  = $this->resource;

        return [
            'id'                 => $divida->id,
            'descricao'          => $divida->descricao,
            'banco'              => (string) ($divida->getAttribute('banco_slug') ?? $divida->banco->slug),
            'total'              => $divida->total,
            'restante'           => $divida->restante,
            'parcela'            => $divida->parcela,
            'parcelas_restantes' => $divida->parcelas_restantes,
            'dia_vencimento'     => $divida->dia_vencimento,
            'proximo_vencimento' => $servico->proximoVencimento($divida, $servico->hoje())->toDateString(),
            'percentual_pago'    => $servico->percentualPago($divida),
            'quitada'            => $divida->restante === 0,
            'origem'             => OrigemDado::do($divida->pluggy_loan_id)->value,
            'conexao_id'         => $divida->conexao_id,
        ];
    }
}
