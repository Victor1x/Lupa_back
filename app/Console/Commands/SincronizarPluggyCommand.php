<?php

namespace App\Console\Commands;

use App\Enums\StatusConexao;
use App\Jobs\SincronizarConexaoJob;
use App\Models\Conexao;
use Illuminate\Console\Attributes\{Description, Signature};
use Illuminate\Console\Command;

#[Signature('pluggy:sincronizar')]
#[Description('Pede à Pluggy a sincronização de todas as conexões ativas (agendado toda madrugada).')]
final class SincronizarPluggyCommand extends Command
{
    public function handle(): int
    {
        $total = 0;

        Conexao::query()
            ->whereNotIn('status', [StatusConexao::ErroDeLogin->value, StatusConexao::AguardandoUsuario->value])
            ->orderBy('id')
            ->each(function (Conexao $conexao) use (&$total): void {
                SincronizarConexaoJob::dispatch($conexao->id, pedirSincronizacao: true);
                $total++;
            });

        $this->info("{$total} conexão(ões) na fila para sincronizar.");

        return self::SUCCESS;
    }
}
