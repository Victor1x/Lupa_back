<?php

namespace App\Actions\Cartao;

use App\DTOs\Cartao\CartaoData;
use App\Models\{Cartao, User};
use Illuminate\Support\Facades\DB;

final class CriarCartaoAction
{
    /** Cria o cartão do usuário e, se vierem, os números dele, numa transação. */
    public function execute(User $user, CartaoData $dados): Cartao
    {
        return DB::transaction(function () use ($user, $dados): Cartao {
            $cartao = Cartao::query()->create([...$dados->preenchidos(), 'user_id' => $user->id]);

            foreach ($dados->finais as $final) {
                $cartao->finais()->create($final->preenchidos());
            }

            return $cartao;
        });
    }
}
