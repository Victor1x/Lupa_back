<?php

namespace App\Actions\Conta;

use App\Models\Conta;

final class ExcluirContaAction
{
    /** Soft delete: some da lista e do painel, mas fica guardada. */
    public function execute(Conta $conta): void
    {
        $conta->delete();
    }
}
