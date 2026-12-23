<?php

namespace App\Http\Resources;

use App\DTOs\Painel\GastosDoDiaData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property GastosDoDiaData $resource */
final class GastosDoDiaResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'filtro'      => $this->resource->filtro->value,
            'dia'         => $this->resource->dia,
            'mes'         => $this->resource->mes,
            'banco'       => $this->resource->banco,
            'total'       => $this->resource->total,
            'subtotais'   => $this->resource->subtotais,
            'lancamentos' => LancamentoResource::collection($this->resource->lancamentos)->toArray($request),
        ];
    }
}
