<?php

namespace App\Actions\Conexao;

use App\Enums\StatusConexao;
use App\Exceptions\Domain\{ConexaoPrecisaReconectarException, PluggyIndisponivelException};
use App\Models\Conexao;
use App\Services\PluggyService;

final class SincronizarConexaoAction
{
    public function __construct(private readonly PluggyService $pluggy)
    {
    }

    /**
     * Pede uma sincronização à Pluggy (à mão). Conexão com erro de login ou esperando
     * código precisa ser refeita pela pessoa: 409.
     *
     * @throws ConexaoPrecisaReconectarException
     * @throws PluggyIndisponivelException
     */
    public function execute(Conexao $conexao): Conexao
    {
        if ($conexao->status->precisaReconectar()) {
            throw new ConexaoPrecisaReconectarException();
        }

        $this->pluggy->sincronizar($conexao->pluggy_item_id);

        $conexao->update(['status' => StatusConexao::Atualizando, 'erro' => null]);

        return $conexao;
    }
}
