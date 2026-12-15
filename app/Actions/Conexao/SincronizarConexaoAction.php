<?php

namespace App\Actions\Conexao;

use App\Enums\StatusConexao;
use App\Exceptions\Domain\{ConexaoPrecisaReconectarException, PluggyIndisponivelException};
use App\Jobs\SincronizarConexaoJob;
use App\Models\Conexao;
use App\Services\PluggyService;

final class SincronizarConexaoAction
{
    public function __construct(private readonly PluggyService $pluggy)
    {
    }

    /**
     * Pede uma sincronização à Pluggy (à mão) e agenda a conferência que importa as contas
     * quando ela terminar. Conexão com erro de login ou esperando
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

        SincronizarConexaoJob::dispatch($conexao->id, false, 1)
            ->delay(now()->addMinutes(SincronizarConexaoJob::MINUTOS_ENTRE_CONFERENCIAS));

        return $conexao;
    }
}
