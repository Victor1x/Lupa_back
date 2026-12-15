<?php

namespace App\Actions\Conta;

use App\DTOs\Conta\ContaData;
use App\Models\{Conta, User};

final class CriarContaAction
{
    public function execute(User $user, ContaData $dados): Conta
    {
        return Conta::query()
            ->create([...$dados->preenchidos(), 'user_id' => $user->id])
            ->load('banco');
    }
}
