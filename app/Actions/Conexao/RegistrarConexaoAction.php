<?php

namespace App\Actions\Conexao;

use App\Exceptions\Domain\PluggyIndisponivelException;
use App\Jobs\SincronizarConexaoJob;
use App\Models\{Conexao, User};
use App\Services\{ConexaoService, PluggyService};
use Illuminate\Validation\ValidationException;

final class RegistrarConexaoAction
{
    public function __construct(
        private readonly PluggyService $pluggy,
        private readonly ConexaoService $conexoes,
    ) {
    }

    /**
     * Confere na Pluggy que o item existe e é deste usuário, guarda a conexão e põe na fila
     * a primeira importação das contas e cartões.
     *
     * @throws PluggyIndisponivelException
     * @throws ValidationException
     */
    public function execute(User $user, string $itemId): Conexao
    {
        $item = $this->pluggy->item($itemId);

        if ($item === null || !$this->conexoes->itemEhDoUsuario($item, $user)) {
            throw ValidationException::withMessages(['item_id' => 'Conexão não encontrada na Pluggy.']);
        }

        $conexao = Conexao::query()->create([
            'user_id'        => $user->id,
            'pluggy_item_id' => $itemId,
            ...$this->conexoes->camposDoItem($item),
        ])->load('banco');

        SincronizarConexaoJob::dispatch($conexao->id, false, 1);

        return $conexao;
    }
}
