<?php

namespace App\Jobs;

use App\Models\Conexao;
use App\Services\{ConexaoService, PluggyService};
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\RateLimited;

/**
 * Atualiza uma conexão a partir do item na Pluggy. Com `pedirSincronizacao`, antes pede à
 * Pluggy para sincronizar (o que a sincronização da madrugada faz). Nesta parte (12.1) só
 * atualiza a conexão; importar contas e lançamentos é da 12.2 e da 12.3.
 */
final class SincronizarConexaoJob implements ShouldQueue
{
    use Queueable;

    /** Espera entre as tentativas quando a Pluggy falha. */
    public int $backoff = 60;

    public function __construct(
        public readonly int $conexaoId,
        public readonly bool $pedirSincronizacao = false,
    ) {
    }

    /**
     * Pedidos à Pluggy: no máximo 15 por minuto (ela aceita 20).
     *
     * @return list<RateLimited>
     */
    public function middleware(): array
    {
        return $this->pedirSincronizacao ? [new RateLimited('pluggy')] : [];
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addHours(2);
    }

    public function handle(PluggyService $pluggy, ConexaoService $conexoes): void
    {
        $conexao = Conexao::query()->find($this->conexaoId);

        if ($conexao === null) {
            return;
        }

        if ($this->pedirSincronizacao && !$conexao->status->precisaReconectar()) {
            $pluggy->sincronizar($conexao->pluggy_item_id);
        }

        $item = $pluggy->item($conexao->pluggy_item_id);

        if ($item === null) {
            $conexao->update(['erro' => 'A conexão foi removida na Pluggy.']);
            $conexao->delete();

            return;
        }

        $conexoes->atualizarDoItem($conexao, $item);
    }
}
