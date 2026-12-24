<?php

namespace App\Http\Resources;

use App\DTOs\Painel\GastosDiariosData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property GastosDiariosData $resource */
final class GastosDiariosResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'filtro' => $this->resource->filtro->value,
            'mes'    => $this->resource->mes,
            'banco'  => $this->resource->banco,
            'total'  => $this->resource->total,
            'bancos' => $this->resource->bancos,
            'dias'   => $this->resource->dias,
        ];
    }
}
