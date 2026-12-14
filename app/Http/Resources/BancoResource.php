<?php

namespace App\Http\Resources;

use App\Models\Banco;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Banco */
final class BancoResource extends JsonResource
{
    /** @return array{id: int, slug: string, nome: string, cor: string} */
    public function toArray(Request $request): array
    {
        return [
            'id'   => $this->id,
            'slug' => $this->slug,
            'nome' => $this->nome,
            'cor'  => $this->cor,
        ];
    }
}
