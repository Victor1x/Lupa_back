<?php

namespace App\Actions\Auth;

use Laravel\Sanctum\PersonalAccessToken;

final class RealizarLogoutAction
{
    /** Apaga só o token usado na requisição; os de outros aparelhos continuam. */
    public function execute(PersonalAccessToken $token): void
    {
        $token->delete();
    }
}
