<?php

namespace App\Http\Resources;

use App\Enums\OrigemDado;

use App\Models\Lancamento;
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Http\Resources\Json\JsonResource;

/** @property Lancamento $resource */
final class LancamentoResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $lancamento = $this->resource;
        $final      = $lancamento->cartaoFinal;
        $categoria  = $lancamento->categoria;

        return [
            'id'          => $lancamento->id,
            'data'        => $lancamento->data->toDateString(),
            'hora'        => $lancamento->hora === null ? null : substr($lancamento->hora, 0, 5),
            'descricao'   => $lancamento->descricao,
            'valor'       => $lancamento->valor,
            'natureza'    => $lancamento->natureza->value,
            'meio'        => $lancamento->meio->value,
            'banco'       => $lancamento->banco->slug,
            'competencia' => $lancamento->competencia,
            'cartao'      => $lancamento->cartao === null ? null : ['id' => $lancamento->cartao->id, 'nome' => $lancamento->cartao->nome],
            'final'       => $final === null ? null : [
                'id'      => $final->id,
                'final'   => $final->final,
                'virtual' => $final->virtual,
                'apelido' => $final->apelido,
            ],
            'categoria'    => $categoria === null ? null : (new CategoriaResource($categoria))->toArray($request),
            'parcelamento' => $lancamento->parcelamento === null ? null : [
                'id'       => $lancamento->parcelamento,
                'parcela'  => $lancamento->parcela,
                'parcelas' => $lancamento->parcelas,
            ],
            'fatura_paga' => $lancamento->fatura_cartao_id === null ? null : [
                'cartao_id'   => $lancamento->fatura_cartao_id,
                'competencia' => $lancamento->fatura_competencia,
            ],
            'origem'     => OrigemDado::do($lancamento->pluggy_transaction_id)->value,
            'conexao_id' => $lancamento->conexao_id,
        ];
    }

    /**
     * O lançamento tem um campo `data` (a data), e o Laravel não embrulha em `data` um resultado
     * que já tem essa chave. Aqui a resposta de um lançamento sempre sai como `{ "data": { … } }`.
     *
     * @param Request $request
     */
    public function toResponse($request): JsonResponse
    {
        return response()->json(['data' => $this->resolve($request)]);
    }
}
