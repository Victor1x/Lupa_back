<?php

namespace App\Http\Resources;

use App\DTOs\Painel\CategoriasData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property CategoriasData $resource */
final class CategoriasResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'mes'        => $this->resource->mes,
            'banco'      => $this->resource->banco,
            'total'      => $this->resource->total,
            'categorias' => $this->resource->categorias,
        ];
    }
}
