<?php

namespace App\Http\Resources;

use App\DTOs\Auth\TokenData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property TokenData $resource */
final class TokenResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'token'     => $this->resource->token,
            'tipo'      => 'Bearer',
            'expira_em' => $this->resource->expiraEm->toIso8601String(),
            'usuario'   => new UserResource($this->resource->usuario),
        ];
    }
}
