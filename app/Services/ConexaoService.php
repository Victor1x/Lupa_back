<?php

namespace App\Services;

use App\Enums\StatusConexao;
use App\Exceptions\Domain\ConexaoNaoEncontradaException;
use App\Models\{Banco, Cartao, Conexao, Conta, Divida, Fatura, Lancamento, User};
use Illuminate\Support\{Carbon, Str};

final class ConexaoService
{
    /** Cor neutra para o banco criado a partir de um conector. */
    private const string COR_DE_BANCO_NOVO = '#6B7280';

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
     * Banco do Lupa para os dados da conexão. Sem banco ligado (conector que não está na
     * tabela, como o "Pluggy Bank" do sandbox), cria um a partir do nome do conector.
     */
    public function bancoParaImportar(Conexao $conexao): Banco
    {
        if ($conexao->banco !== null) {
            return $conexao->banco;
        }

        $slug  = Str::limit(Str::slug($conexao->conector_nome), 40, '') ?: "pluggy-{$conexao->conector_id}";
        $banco = Banco::query()->firstOrCreate(['slug' => $slug], [
            'nome' => Str::limit($conexao->conector_nome, 80, ''),
            'cor'  => self::COR_DE_BANCO_NOVO,
        ]);

        $conexao->update(['banco_id' => $banco->id]);
        $conexao->setRelation('banco', $banco);

        return $banco;
    }

    /**
     * Desliga da Pluggy as contas e os cartões da conexão (desconectada, removida ou que
     * sumiram da Pluggy): os dados ficam no Lupa e voltam a ser editados à mão.
     *
     * @param list<string>|null $manter ids da Pluggy que continuam ligados (null = desliga todos)
     */
    public function desligarDados(Conexao $conexao, ?array $manter = null): void
    {
        $desligar = ['conexao_id' => null, 'pluggy_account_id' => null];

        Conta::withTrashed()->where('conexao_id', $conexao->id)
            ->when($manter !== null, fn ($query) => $query->whereNotIn('pluggy_account_id', $manter))
            ->update($desligar);

        $cartoes = Cartao::query()->where('conexao_id', $conexao->id)
            ->when($manter !== null, fn ($query) => $query->whereNotIn('pluggy_account_id', $manter));

        // As faturas do banco saem junto: o painel volta a calcular a fatura desses cartões (12.4).
        Fatura::query()->whereIn('cartao_id', (clone $cartoes)->select('id'))->delete();

        $cartoes->update([...$desligar, 'fechamento_do_banco' => false, 'vencimento_do_banco' => false]);

        // Desconectar de vez: os lançamentos ficam no Lupa, como digitados à mão (12.3).
        if ($manter === null) {
            Lancamento::withTrashed()->where('conexao_id', $conexao->id)
                ->update(['conexao_id' => null, 'pluggy_transaction_id' => null, 'fatura_prevista' => null, 'removido_no_banco' => false]);

            Divida::withTrashed()->where('conexao_id', $conexao->id)->update(['conexao_id' => null, 'pluggy_loan_id' => null]);
        }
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
