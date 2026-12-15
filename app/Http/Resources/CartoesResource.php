<?php

namespace App\Http\Resources;

use App\DTOs\Painel\CartoesData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property CartoesData $resource */
final class CartoesResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'mes'           => $this->resource->mes,
            'banco'         => $this->resource->banco,
            'total_faturas' => $this->resource->totalFaturas,
            'cartoes'       => $this->resource->cartoes,
        ];
    }
}
