<?php

namespace App\Http\Resources;

use App\DTOs\Painel\SaldosData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property SaldosData $resource */
final class SaldosResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'banco'    => $this->resource->banco,
            'total'    => $this->resource->total,
            'por_tipo' => array_map(fn (array $tipo): array => [
                'tipo'       => $tipo['tipo']->value,
                'valor'      => $tipo['valor'],
                'percentual' => $tipo['percentual'],
            ], $this->resource->porTipo),
            'por_banco' => $this->resource->porBanco,
        ];
    }
}
