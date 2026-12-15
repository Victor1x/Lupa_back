<?php

namespace App\Actions\Cartao;

use App\DTOs\Cartao\CartaoData;
use App\Models\Cartao;
use App\Services\CompetenciaService;
use Illuminate\Support\Facades\DB;

final class AtualizarCartaoAction
{
    public function __construct(private readonly CompetenciaService $competencias)
    {
    }

    /**
     * Muda só os campos enviados (PATCH). Se o dia de fechamento mudou, recalcula o mês
     * das compras recentes na mesma transação.
     *
     * @return ?int quantos lançamentos mudaram de mês; null se o fechamento não mudou
     */
    public function execute(Cartao $cartao, CartaoData $dados): ?int
    {
        return DB::transaction(function () use ($cartao, $dados): ?int {
            $cartao->fill($dados->preenchidos())->save();

            return $cartao->wasChanged('dia_fechamento')
                ? $this->competencias->recalcularDoCartao($cartao)
                : null;
        });
    }
}
