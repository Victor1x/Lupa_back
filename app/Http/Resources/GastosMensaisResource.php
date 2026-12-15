<?php

namespace App\Http\Resources;

use App\DTOs\Painel\GastosMensaisData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property GastosMensaisData $resource */
final class GastosMensaisResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'filtro' => $this->resource->filtro->value,
            'ate'    => $this->resource->ate,
            'banco'  => $this->resource->banco,
            'bancos' => $this->resource->bancos,
            'meses'  => $this->resource->meses,
        ];
    }
}
