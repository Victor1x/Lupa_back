<?php

namespace App\Http\Resources;

use App\DTOs\Painel\ParcelamentosData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * `GET /v1/painel/parcelamentos` (nota 17).
 *
 * @property ParcelamentosData $resource
 */
final class ParcelamentosResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'banco'   => $this->resource->banco,
            'mes'     => $this->resource->mes,
            'totais'  => $this->resource->totais,
            'compras' => $this->resource->compras,
        ];
    }
}
