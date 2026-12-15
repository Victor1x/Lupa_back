<?php

namespace App\Actions\Divida;

use App\Models\Divida;

final class ExcluirDividaAction
{
    /** Soft delete: a linha fica guardada com `deleted_at` e some de todo o resto. */
    public function execute(Divida $divida): void
    {
        $divida->delete();
    }
}
