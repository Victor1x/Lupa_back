<?php

namespace App\Policies;

use App\Models\{Investimento, User};

/** Só o dono vê o investimento (12.6: não há edição manual). */
final class InvestimentoPolicy
{
    public function view(User $user, Investimento $investimento): bool
    {
        return $investimento->user_id === $user->id;
    }
}
