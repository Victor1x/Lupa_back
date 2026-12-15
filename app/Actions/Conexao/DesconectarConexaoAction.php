<?php

namespace App\Actions\Conexao;

use App\Exceptions\Domain\PluggyIndisponivelException;
use App\Models\Conexao;
use App\Services\PluggyService;

final class DesconectarConexaoAction
{
    public function __construct(private readonly PluggyService $pluggy)
    {
    }

    /**
     * Apaga o item na Pluggy (revoga o acesso ao banco) e faz soft delete da conexão.
     * Os dados já importados no Lupa ficam.
     *
     * @throws PluggyIndisponivelException
     */
    public function execute(Conexao $conexao): void
    {
        $this->pluggy->apagar($conexao->pluggy_item_id);

        $conexao->delete();
    }
}
