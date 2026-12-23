<?php

namespace App\Http\Resources;

use App\DTOs\Cartao\FaturaDoCartaoData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property FaturaDoCartaoData $resource */
final class FaturaDoCartaoResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $fatura = $this->resource;

        return [
            'cartao' => [
                'id'              => $fatura->cartao->id,
                'nome'            => $fatura->cartao->nome,
                'banco'           => $fatura->cartao->banco->slug,
                'final_principal' => $fatura->finalPrincipal,
            ],
            'competencia'  => $fatura->competencia,
            'situacao'     => $fatura->situacao->value,
            'inicio'       => $fatura->inicio,
            'fim'          => $fatura->fim,
            'fechamento'   => $fatura->fechamento,
            'vencimento'   => $fatura->vencimento,
            'resumo'       => $fatura->resumo,
            'por_numero'   => $fatura->porNumero,
            'final'        => $fatura->finalFiltrado,
            'lancamentos'  => LancamentoResource::collection($fatura->lancamentos)->toArray($request),
            'competencias' => $fatura->competencias,
        ];
    }
}
