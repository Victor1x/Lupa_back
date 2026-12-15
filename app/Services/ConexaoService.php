<?php

namespace App\Services;

use App\Enums\StatusConexao;
use App\Exceptions\Domain\ConexaoNaoEncontradaException;
use App\Models\{Banco, Conexao, User};
use Illuminate\Support\{Carbon, Str};

final class ConexaoService
{
    /**
     * A conexão do id, se o usuário puder (`view`, `update` ou `delete` da ConexaoPolicy).
     * Não existe, foi desconectada ou é de outro usuário: 404, sem revelar qual dos casos.
     *
     * @throws ConexaoNaoEncontradaException
     */
    public function doUsuario(User $user, int $id, string $habilidade): Conexao
    {
        $conexao = Conexao::query()->with('banco')->find($id);

        if ($conexao === null || $user->cannot($habilidade, $conexao)) {
            throw new ConexaoNaoEncontradaException();
        }

        return $conexao;
    }

    /**
     * Os campos da conexão a partir do item da Pluggy (sem o dono e sem o id do item).
     *
     * @param  array<string, mixed>  $item
     * @return array{conector_id: int, conector_nome: string, banco_id: int|null, status: StatusConexao, status_execucao: string|null, erro: string|null, sincronizado_em: Carbon|null, proxima_sincronizacao_em: Carbon|null}
     */
    public function camposDoItem(array $item): array
    {
        $conectorNome = Str::limit($this->texto(data_get($item, 'connector.name')) ?? 'Banco', 120, '');

        return [
            'conector_id'              => (int) data_get($item, 'connector.id'),
            'conector_nome'            => $conectorNome,
            'banco_id'                 => $this->bancoDoConector($conectorNome),
            'status'                   => StatusConexao::daPluggy($this->texto(data_get($item, 'status'))),
            'status_execucao'          => $this->texto(data_get($item, 'executionStatus')),
            'erro'                     => ($erro = $this->texto(data_get($item, 'error.message'))) !== null ? Str::limit($erro, 255, '') : null,
            'sincronizado_em'          => $this->data(data_get($item, 'lastUpdatedAt')),
            'proxima_sincronizacao_em' => $this->data(data_get($item, 'nextAutoSyncAt')),
        ];
    }

    /**
     * Atualiza a conexão com o item mais recente da Pluggy.
     *
     * @param  array<string, mixed>  $item
     */
    public function atualizarDoItem(Conexao $conexao, array $item): Conexao
    {
        $conexao->update($this->camposDoItem($item));

        return $conexao;
    }

    /**
     * O banco do Lupa cujo nome (ou slug) aparece no nome do conector, sem acento e sem maiúsculas.
     * "Nubank" → nubank; "C6 Bank" → c6; "Pluggy Bank" → null.
     */
    public function bancoDoConector(string $conectorNome): ?int
    {
        $conector = $this->normalizar($conectorNome);

        foreach (Banco::query()->orderBy('id')->get(['id', 'slug', 'nome']) as $banco) {
            if (str_contains($conector, $this->normalizar($banco->nome)) || $conector === $this->normalizar($banco->slug)) {
                return $banco->id;
            }
        }

        return null;
    }

    /**
     * O item é deste usuário? (o connect token foi pedido com `clientUserId` = id do usuário)
     *
     * @param  array<string, mixed>  $item
     */
    public function itemEhDoUsuario(array $item, User $user): bool
    {
        return (string) data_get($item, 'clientUserId') === (string) $user->id;
    }

    private function normalizar(string $texto): string
    {
        return Str::of($texto)->ascii()->lower()->replaceMatches('/[^a-z0-9]+/', '')->toString();
    }

    private function texto(mixed $valor): ?string
    {
        return is_string($valor) && $valor !== '' ? $valor : null;
    }

    private function data(mixed $valor): ?Carbon
    {
        return is_string($valor) && $valor !== '' ? Carbon::parse($valor) : null;
    }
}
