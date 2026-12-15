<?php

namespace App\Http\Resources;

use App\Enums\OrigemDado;
use App\Models\Conta;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property Conta $resource */
final class ContaResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $conta = $this->resource;

        return [
            'id'            => $conta->id,
            'banco'         => $conta->banco->slug,
            'tipo'          => $conta->tipo->value,
            'tipo_nome'     => $conta->tipo->label(),
            'saldo'         => $conta->saldo,
            'atualizado_em' => $conta->updated_at?->clone()->setTimezone((string) config('app.timezone_negocio'))->toIso8601String(),
            'origem'        => OrigemDado::do($conta->pluggy_account_id)->value,
            'conexao_id'    => $conta->conexao_id,
        ];
    }
}
