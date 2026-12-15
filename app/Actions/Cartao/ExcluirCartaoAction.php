<?php

namespace App\Actions\Cartao;

use App\Exceptions\Domain\CartaoComLancamentosException;
use App\Models\{Cartao, Lancamento};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class ExcluirCartaoAction
{
    /**
     * Apaga de vez o cartão e os números dele.
     * Com lançamentos visíveis (compras no cartão ou pagamentos da fatura dele): 409.
     * Os lançamentos apagados (guardados) que apontam para ele são apagados de vez junto.
     *
     * @throws CartaoComLancamentosException
     */
    public function execute(Cartao $cartao): void
    {
        $doCartao = fn (Builder $query): Builder => $query
            ->where('cartao_id', $cartao->id)
            ->orWhere('fatura_cartao_id', $cartao->id);

        $visiveis = Lancamento::query()->where($doCartao)->count();

        if ($visiveis > 0) {
            throw new CartaoComLancamentosException($visiveis);
        }

        DB::transaction(function () use ($cartao, $doCartao): void {
            Lancamento::onlyTrashed()->where($doCartao)->forceDelete();
            $cartao->finais()->delete();
            $cartao->delete();
        });
    }
}
