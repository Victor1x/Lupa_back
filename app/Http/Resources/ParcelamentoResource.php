<?php

namespace App\Http\Resources;

use App\Models\Lancamento;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A compra parcelada: dados da compra (tirados da 1ª parcela) e a lista de parcelas.
 *
 * @property Collection<int, Lancamento> $resource
 */
final class ParcelamentoResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $parcelas = $this->resource;
        $primeira = (new LancamentoResource($parcelas->firstOrFail()))->toArray($request);

        return [
            'id'          => $primeira['parcelamento']['id'],
            'descricao'   => $primeira['descricao'],
            'valor_total' => (int) $parcelas->sum('valor'),
            'parcelas'    => $parcelas->count(),
            'data_compra' => $primeira['data'],
            'hora'        => $primeira['hora'],
            'banco'       => $primeira['banco'],
            'cartao'      => $primeira['cartao'],
            'final'       => $primeira['final'],
            'categoria'   => $primeira['categoria'],
            'itens'       => $parcelas->map(fn (Lancamento $parcela): array => [
                'id'          => $parcela->id,
                'parcela'     => $parcela->parcela,
                'valor'       => $parcela->valor,
                'data'        => $parcela->data->toDateString(),
                'competencia' => $parcela->competencia,
            ])->values()->all(),
        ];
    }
}
