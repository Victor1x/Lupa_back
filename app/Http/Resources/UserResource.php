<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
final class UserResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id'            => $this->id,
            'name'          => $this->name,
            'username'      => $this->username,
            'papel'         => $this->papel->value,
            'ativo'         => $this->estaAtivo(),
            'desativado_em' => $this->desativado_em?->toIso8601String(),
            'criado_em'     => $this->created_at?->toIso8601String(),
        ];
    }
}
