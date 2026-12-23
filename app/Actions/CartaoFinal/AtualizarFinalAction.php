<?php

namespace App\Actions\CartaoFinal;

use App\DTOs\Cartao\CartaoFinalData;
use App\Enums\Natureza;
use App\Models\CartaoFinal;
use Illuminate\Support\Facades\DB;

final class AtualizarFinalAction
{
    /**
     * Muda o apelido, se é virtual e/ou a categoria (PATCH). Com categoria, os gastos já gravados
     * deste número passam para ela (decisão 2 da 20); sem categoria, os gastos ficam como estão.
     *
     * @return int quantos gastos mudaram de categoria
     */
    public function execute(CartaoFinal $final, CartaoFinalData $dados): int
    {
        return DB::transaction(function () use ($final, $dados): int {
            $final->fill($dados->preenchidos())->save();

            if (!$dados->categoriaEnviada || $dados->categoriaId === null) {
                return 0;
            }

            return $final->lancamentos()
                ->where('natureza', Natureza::Gasto)
                ->where(fn ($consulta) => $consulta->whereNull('categoria_id')->orWhere('categoria_id', '!=', $dados->categoriaId))
                ->update(['categoria_id' => $dados->categoriaId]);
        });
    }
}
