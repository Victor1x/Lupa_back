<?php

namespace App\Services;

use App\Enums\StatusConexao;
use App\Exceptions\Domain\ConexaoNaoEncontradaException;
use App\Models\{Banco, Cartao, Conexao, Conta, Divida, Fatura, Investimento, Lancamento, User};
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
        $campos = $this->camposDoItem($item);

        // Conector que não diz o banco: o banco achado pelas contas (ou escolhido à mão) fica.
        if ($this->escondeBanco($campos['conector_id'])) {
            unset($campos['banco_id']);
        }

        $conexao->update($campos);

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

    /** O conector não diz qual é o banco (MeuPluggy, 12.7)? */
    public function escondeBanco(int $conectorId): bool
    {
        /** @var list<int> $conectores */
        $conectores = config('pluggy.conectores_sem_banco', []);

        return in_array($conectorId, $conectores, true);
    }

    /** O banco foi criado só a partir do nome do conector (ex.: "MeuPluggy")? */
    public function ehBancoDoConector(Banco $banco, Conexao $conexao): bool
    {
        return $banco->slug === $this->slugDoConector($conexao);
    }

    /**
     * O banco de verdade de uma conexão de conector que não diz o banco, pelo nome da conta
     * corrente (ou da poupança) que a Pluggy manda (ex.: "C6 BANK" → C6 Bank). Banco que não
     * está na lista do Lupa é criado com esse nome. Null quando não precisa trocar: conector
     * que diz o banco, banco já achado ou escolhido à mão, ou nenhuma conta com nome.
     *
     * @param  list<array<string, mixed>>  $contasDaPluggy
     */
    public function bancoDasContas(Conexao $conexao, array $contasDaPluggy): ?Banco
    {
        if (!$this->escondeBanco($conexao->conector_id)) {
            return null;
        }

        if ($conexao->banco !== null && !$this->ehBancoDoConector($conexao->banco, $conexao)) {
            return null;
        }

        $nome = null;

        foreach (['CHECKING_ACCOUNT', 'SAVINGS_ACCOUNT'] as $subtipo) {
            foreach ($contasDaPluggy as $conta) {
                $nomeDaConta = $this->texto($conta['name'] ?? null);

                if ($nome === null && ($conta['subtype'] ?? null) === $subtipo && $nomeDaConta !== null) {
                    $nome = trim($nomeDaConta);
                }
            }
        }

        if ($nome === null || $nome === '') {
            return null;
        }

        $id = $this->bancoDoConector($nome);

        if ($id !== null) {
            return Banco::query()->findOrFail($id);
        }

        return Banco::query()->firstOrCreate(
            ['slug' => Str::limit(Str::slug($nome), 40, '') ?: "pluggy-{$conexao->conector_id}"],
            ['nome' => Str::limit(Str::title(Str::lower($nome)), 80, ''), 'cor' => self::COR_DE_BANCO_NOVO],
        );
    }

    /**
     * Banco do Lupa para os dados da conexão. Sem banco ligado, usa o banco onde os dados da
     * conexão já estão (16, regra A3); sem dados (conector que não está na tabela, como o
     * "Pluggy Bank" do sandbox), cria um a partir do nome do conector (regra A4).
     */
    public function bancoParaImportar(Conexao $conexao): Banco
    {
        if ($conexao->banco !== null) {
            return $conexao->banco;
        }

        $banco = $this->bancoDosDados($conexao) ?? $this->criarBancoDoConector($conexao);

        $conexao->update(['banco_id' => $banco->id]);
        $conexao->setRelation('banco', $banco);

        return $banco;
    }

    /** O banco onde já estão as contas ou os cartões desta conexão (o de menor id, se houver mais de um). */
    private function bancoDosDados(Conexao $conexao): ?Banco
    {
        return Banco::query()
            ->whereIn('id', Conta::withTrashed()->where('conexao_id', $conexao->id)->select('banco_id'))
            ->orWhereIn('id', Cartao::query()->where('conexao_id', $conexao->id)->select('banco_id'))
            ->orderBy('id')
            ->first();
    }

    private function criarBancoDoConector(Conexao $conexao): Banco
    {
        $slug  = $this->slugDoConector($conexao);
        $banco = Banco::query()->firstOrCreate(['slug' => $slug], [
            'nome' => Str::limit($conexao->conector_nome, 80, ''),
            'cor'  => self::COR_DE_BANCO_NOVO,
        ]);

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

            // Os investimentos ficam no Lupa, desligados (12.6, decisão 7).
            Investimento::withTrashed()->where('conexao_id', $conexao->id)->update(['conexao_id' => null, 'pluggy_investment_id' => null]);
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

    private function slugDoConector(Conexao $conexao): string
    {
        return Str::limit(Str::slug($conexao->conector_nome), 40, '') ?: "pluggy-{$conexao->conector_id}";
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
