<?php

namespace App\Actions\Divida;

use App\DTOs\Divida\DividaData;
use App\Models\{Divida, User};

final class CriarDividaAction
{
    /** O dono é sempre o usuário do token, nunca um dado do corpo. */
    public function execute(User $user, DividaData $dados): Divida
    {
        return Divida::query()->create([...$dados->preenchidos(), 'user_id' => $user->id]);
    }
}
