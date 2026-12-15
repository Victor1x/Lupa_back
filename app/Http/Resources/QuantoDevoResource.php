<?php

namespace App\Http\Resources;

use App\DTOs\Painel\QuantoDevoData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property QuantoDevoData $resource */
final class QuantoDevoResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'hoje'                  => $this->resource->hoje,
            'banco'                 => $this->resource->banco,
            'total'                 => $this->resource->total,
            'pagamentos_sem_fatura' => $this->resource->pagamentosSemFatura,
            'aviso'                 => $this->resource->aviso,
            'cartoes'               => $this->resource->cartoes,
        ];
    }
}
