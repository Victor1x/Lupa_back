<?php

namespace App\Actions\Conexao;

use App\Enums\StatusConexao;
use App\Exceptions\Domain\{ConexaoPrecisaReconectarException, PluggyIndisponivelException};
use App\Jobs\SincronizarConexaoJob;
use App\Models\Conexao;
use App\Services\{ConexaoService, PluggyService};

final class SincronizarConexaoAction
{
    /** Códigos da Pluggy que não são falha (12.7). */
    private const string JA_ATUALIZANDO = 'ITEM_IS_ALREADY_UPDATING';

    private const string NAO_ACEITA_MANUAL = 'MEU_PLUGGY_ITEM_UPDATE_NOT_ALLOWED';

    public function __construct(
        private readonly PluggyService $pluggy,
        private readonly ConexaoService $conexoes,
    ) {
    }

    /**
     * Sincronização à mão (12.1, corrigida na 12.7).
     *
     * - Status guardado pede reconexão: relê o item na Pluggy; só recusa (409) se ela ainda pedir.
     * - Conexão que se atualiza sozinha (MeuPluggy): não pede nada à Pluggy; só lê e importa.
     * - As outras: pede a sincronização e agenda a conferência; "já está atualizando" não é erro.
     *
     * @throws ConexaoPrecisaReconectarException
     * @throws PluggyIndisponivelException
     */
    public function execute(Conexao $conexao): Conexao
    {
        if ($conexao->status->precisaReconectar()) {
            $this->conferirReconexao($conexao);
        }

        if ($conexao->atualizaSozinha()) {
            return $this->lerEImportar($conexao);
        }

        try {
            $this->pluggy->sincronizar($conexao->pluggy_item_id);
        } catch (PluggyIndisponivelException $erro) {
            if ($erro->codigoDaPluggy === self::NAO_ACEITA_MANUAL) {
                return $this->lerEImportar($conexao);
            }

            if ($erro->codigoDaPluggy !== self::JA_ATUALIZANDO) {
                throw $erro;
            }
        }

        $conexao->update(['status' => StatusConexao::Atualizando, 'erro' => null]);

        SincronizarConexaoJob::dispatch($conexao->id, false, 1)
            ->delay(now()->addMinutes(SincronizarConexaoJob::MINUTOS_ENTRE_CONFERENCIAS));

        return $conexao;
    }

    /**
     * O status guardado pode estar velho (sem webhook, nada o atualiza depois de reconectar):
     * relê o item e só recusa se a Pluggy ainda pedir que a pessoa refaça o login.
     *
     * @throws ConexaoPrecisaReconectarException
     * @throws PluggyIndisponivelException
     */
    private function conferirReconexao(Conexao $conexao): void
    {
        $item = $this->pluggy->item($conexao->pluggy_item_id);

        if ($item !== null) {
            $this->conexoes->atualizarDoItem($conexao, $item);
        }

        if ($item === null || $conexao->status->precisaReconectar()) {
            throw new ConexaoPrecisaReconectarException();
        }
    }

    /** Lê o item e importa o que ele já tem, sem pedir sincronização à Pluggy. */
    private function lerEImportar(Conexao $conexao): Conexao
    {
        SincronizarConexaoJob::dispatch($conexao->id);

        return $conexao;
    }
}
