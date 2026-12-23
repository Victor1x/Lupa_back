<?php

namespace App\Http\Resources;

use App\Enums\OrigemDado;
use App\Models\{Cartao, CartaoFinal};
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Cartão para os selects do formulário: dados do cartão e os números (físico e virtuais).
 *
 * @property Cartao $resource
 */
final class CartaoResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $cartao = $this->resource;

        return [
            'id'             => $cartao->id,
            'nome'           => $cartao->nome,
            'banco'          => $cartao->banco->slug,
            'limite'         => $cartao->limite,
            'dia_fechamento' => $cartao->dia_fechamento,
            'dia_vencimento' => $cartao->dia_vencimento,
            'origem'         => OrigemDado::do($cartao->pluggy_account_id)->value,
            'conexao_id'     => $cartao->conexao_id,
            'dias_do_banco'  => ['fechamento' => $cartao->fechamento_do_banco, 'vencimento' => $cartao->vencimento_do_banco],
            'finais'         => $cartao->finais->sortBy('final')->values()->map(fn (CartaoFinal $final): array => [
                'id'        => $final->id,
                'final'     => $final->final,
                'virtual'   => $final->virtual,
                'apelido'   => $final->apelido,
                'categoria' => $final->categoria === null ? null : ['slug' => $final->categoria->slug, 'nome' => $final->categoria->nome],
            ])->all(),
        ];
    }
}
