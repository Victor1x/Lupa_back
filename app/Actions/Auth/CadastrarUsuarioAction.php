<?php

namespace App\Actions\Auth;

use App\DTOs\Auth\CadastroData;
use App\Models\User;

final class CadastrarUsuarioAction
{
    public function execute(CadastroData $data): User
    {
        return User::query()->create($data->toArray());
    }
}
