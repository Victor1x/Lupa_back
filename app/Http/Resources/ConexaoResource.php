<?php

namespace App\Http\Resources;

use App\Models\Conexao;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/** @property Conexao $resource */
final class ConexaoResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $conexao = $this->resource;

        return [
            'id'                       => $conexao->id,
            'pluggy_item_id'           => $conexao->pluggy_item_id,
            'banco'                    => $conexao->banco?->slug,
            'conector_nome'            => $conexao->conector_nome,
            'status'                   => $conexao->status->value,
            'status_nome'              => $conexao->status->label(),
            'erro'                     => $conexao->erro,
            'sincronizado_em'          => $this->noFuso($conexao->sincronizado_em),
            'proxima_sincronizacao_em' => $this->noFuso($conexao->proxima_sincronizacao_em),
            'atualiza_sozinha'         => $conexao->atualizaSozinha(),
        ];
    }

    private function noFuso(?Carbon $data): ?string
    {
        return $data?->clone()->setTimezone((string) config('app.timezone_negocio'))->toIso8601String();
    }
}
