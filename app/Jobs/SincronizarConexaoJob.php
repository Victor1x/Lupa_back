<?php

namespace App\Jobs;

use App\Actions\Pluggy\{ImportarContasDaPluggyAction, ImportarDividasDaPluggyAction, ImportarFaturasDaPluggyAction, ImportarInvestimentosDaPluggyAction, ImportarLancamentosDaPluggyAction};
use App\Enums\StatusConexao;
use App\Exceptions\Domain\PluggyIndisponivelException;
use App\Models\Conexao;
use App\Services\{ConexaoService, PluggyService};
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\RateLimited;

/**
 * Atualiza uma conexão a partir do item na Pluggy e, com o item atualizado, importa as contas
 * e os cartões (12.2). Com `pedirSincronizacao`, antes pede à Pluggy para sincronizar (o que a
 * madrugada faz). Sem webhook, enquanto a Pluggy ainda sincroniza, confere de novo a cada
 * 2 minutos, por até 30 minutos (`conferencia` conta as voltas).
 */
final class SincronizarConexaoJob implements ShouldQueue
{
    use Queueable;

    /** Espera entre as tentativas quando a Pluggy falha. */
    public int $backoff = 60;

    /** Conferências enquanto a Pluggy sincroniza: 15 × 2 minutos = 30 minutos. */
    public const int MAX_CONFERENCIAS = 15;

    public const int MINUTOS_ENTRE_CONFERENCIAS = 2;

    public function __construct(
        public readonly int $conexaoId,
        public readonly bool $pedirSincronizacao = false,
        public readonly int $conferencia = 0,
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

    public function handle(
        PluggyService $pluggy,
        ConexaoService $conexoes,
        ImportarContasDaPluggyAction $importar,
        ImportarFaturasDaPluggyAction $importarFaturas,
        ImportarLancamentosDaPluggyAction $importarLancamentos,
        ImportarDividasDaPluggyAction $importarDividas,
        ImportarInvestimentosDaPluggyAction $importarInvestimentos,
    ): void {
        $conexao = Conexao::query()->find($this->conexaoId);

        if ($conexao === null) {
            return;
        }

        if ($this->pedirSincronizacao && !$conexao->status->precisaReconectar() && !$conexao->atualizaSozinha()) {
            $this->pedirSincronizacao($pluggy, $conexao);
        }

        $item = $pluggy->item($conexao->pluggy_item_id);

        if ($item === null) {
            $conexao->update(['erro' => 'A conexão foi removida na Pluggy.']);
            $conexoes->desligarDados($conexao);
            $conexao->delete();

            return;
        }

        $conexoes->atualizarDoItem($conexao, $item);

        if ($conexao->status === StatusConexao::Atualizada) {
            // Faturas antes dos lançamentos: os dias do cartão e os vencimentos reais já valem
            // para o mês das compras e para ligar o pagamento de fatura (12.4).
            $importar->execute($conexao);
            $importarFaturas->execute($conexao);
            $importarLancamentos->execute($conexao);
            $importarDividas->execute($conexao);
            $importarInvestimentos->execute($conexao);

            return;
        }

        if ($this->deveConferirDeNovo($conexao)) {
            self::dispatch($conexao->id, false, $this->conferencia + 1)
                ->delay(now()->addMinutes(self::MINUTOS_ENTRE_CONFERENCIAS));
        }
    }

    /** Só volta quem pediu a sincronização (botão, registro ou madrugada), nunca o webhook. */
    private function deveConferirDeNovo(Conexao $conexao): bool
    {
        return $conexao->status === StatusConexao::Atualizando
            && ($this->pedirSincronizacao || $this->conferencia > 0)
            && $this->conferencia < self::MAX_CONFERENCIAS;
    }

    /**
     * Pede a sincronização à Pluggy. Item que já está atualizando ou que não aceita
     * sincronização manual (MeuPluggy) não é erro: o job só segue para a leitura (12.7).
     *
     * @throws PluggyIndisponivelException
     */
    private function pedirSincronizacao(PluggyService $pluggy, Conexao $conexao): void
    {
        try {
            $pluggy->sincronizar($conexao->pluggy_item_id);
        } catch (PluggyIndisponivelException $erro) {
            if (!in_array($erro->codigoDaPluggy, ['ITEM_IS_ALREADY_UPDATING', 'MEU_PLUGGY_ITEM_UPDATE_NOT_ALLOWED'], true)) {
                throw $erro;
            }
        }
    }
}
