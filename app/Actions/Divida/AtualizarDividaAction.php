<?php

namespace App\Actions\Divida;

use App\DTOs\Divida\DividaData;
use App\Models\Divida;

final class AtualizarDividaAction
{
    /** Muda só os campos enviados (PATCH). */
    public function execute(Divida $divida, DividaData $dados): Divida
    {
        $divida->fill($dados->preenchidos())->save();

        return $divida;
    }
}
