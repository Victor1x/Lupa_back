<?php

namespace App\Http\Resources;

use App\Models\Categoria;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property Categoria $resource */
final class CategoriaResource extends JsonResource
{
    /** @return array{slug: string, nome: string, cor: string, icone: string} */
    public function toArray(Request $request): array
    {
        return [
            'slug'  => $this->resource->slug,
            'nome'  => $this->resource->nome,
            'cor'   => $this->resource->cor,
            'icone' => $this->resource->icone,
        ];
    }
}
