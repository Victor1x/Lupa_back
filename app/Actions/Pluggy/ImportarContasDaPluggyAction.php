<?php

namespace App\Actions\Pluggy;

use App\Actions\Conexao\TrocarBancoDaConexaoAction;
use App\Enums\TipoConta;
use App\Exceptions\Domain\PluggyIndisponivelException;
use App\Models\{Banco, Cartao, Conexao, Conta};
use App\Services\{CompetenciaService, ConexaoService, PluggyService};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\{Carbon, Str};
use Illuminate\Support\Facades\{DB, Log};

/**
 * Importa as contas da Pluggy de uma conexão (12.2): conta corrente e poupança viram conta do
 * Lupa (com o saldo do banco) e cartão de crédito vira cartão (limite, dias e o número).
 * Idempotente pelo `pluggy_account_id`; tudo numa transação por conexão.
 */
final class ImportarContasDaPluggyAction
{
    /** Dias usados ao criar um cartão quando o banco não manda as datas (Open Finance não manda o fechamento). */
    private const int FECHAMENTO_PADRAO = 1;

    private const int VENCIMENTO_PADRAO = 10;

    /** Subtipos da Pluggy que viram conta do Lupa. */
    private const array TIPOS_DE_CONTA = [
        'CHECKING_ACCOUNT' => TipoConta::Corrente,
        'SAVINGS_ACCOUNT'  => TipoConta::Poupanca,
    ];

    private const string CARTAO_DE_CREDITO = 'CREDIT_CARD';

    public function __construct(
        private readonly PluggyService $pluggy,
        private readonly ConexaoService $conexoes,
        private readonly CompetenciaService $competencias,
        private readonly TrocarBancoDaConexaoAction $trocarBanco,
    ) {
    }

    /**
     * @return array{contas: int, cartoes: int, ignoradas: int}
     *
     * @throws PluggyIndisponivelException
     */
    public function execute(Conexao $conexao): array
    {
        $contasDaPluggy = $this->pluggy->contas($conexao->pluggy_item_id);

        return DB::transaction(function () use ($conexao, $contasDaPluggy): array {
            // Conector que não diz o banco (MeuPluggy): acha o banco pelas contas e leva para
            // ele o que já tinha sido importado no banco do conector (12.7, item d).
            $doBanco = $this->conexoes->bancoDasContas($conexao, $contasDaPluggy);

            if ($doBanco !== null) {
                $this->trocarBanco->execute($conexao, $doBanco);
            }

            $banco    = $this->conexoes->bancoParaImportar($conexao);
            $vistas   = [];
            $contagem = ['contas' => 0, 'cartoes' => 0, 'ignoradas' => 0];

            foreach ($contasDaPluggy as $dados) {
                $id      = Str::lower($this->texto($dados['id'] ?? null));
                $subtipo = $this->texto($dados['subtype'] ?? null);

                if ($id === '') {
                    continue;
                }

                $vistas[] = $id;
                $tipo     = self::TIPOS_DE_CONTA[$subtipo] ?? null;

                $importada = match (true) {
                    $tipo !== null                       => $this->conta($conexao, $banco, $id, $tipo, $dados),
                    $subtipo === self::CARTAO_DE_CREDITO => $this->cartao($conexao, $banco, $id, $dados),
                    default                              => false,
                };

                if (!$importada) {
                    $contagem['ignoradas']++;
                    Log::info('Pluggy: conta não importada.', ['conexao_id' => $conexao->id, 'subtipo' => $subtipo]);

                    continue;
                }

                $contagem[$tipo !== null ? 'contas' : 'cartoes']++;
            }

            $this->conexoes->desligarDados($conexao, $vistas);

            return $contagem;
        });
    }

    /**
     * Cria, liga (conta manual do mesmo banco e tipo) ou atualiza a conta. Conta que você
     * apagou não volta; se o banco já tem uma conta desse tipo ligada a outra conta da
     * Pluggy, fica de fora (uma de cada tipo por banco).
     *
     * @param array<string, mixed> $dados
     */
    private function conta(Conexao $conexao, Banco $banco, string $pluggyId, TipoConta $tipo, array $dados): bool
    {
        $conta = Conta::withTrashed()->where('pluggy_account_id', $pluggyId)->first()
            ?? Conta::query()->where(['user_id' => $conexao->user_id, 'banco_id' => $banco->id, 'tipo' => $tipo])->first();

        if ($conta !== null && ($conta->trashed() || ($conta->pluggy_account_id !== null && $conta->pluggy_account_id !== $pluggyId))) {
            return false;
        }

        $conta ??= new Conta(['user_id' => $conexao->user_id, 'banco_id' => $banco->id, 'tipo' => $tipo]);

        $conta->fill([
            'conexao_id'        => $conexao->id,
            'pluggy_account_id' => $pluggyId,
            'saldo'             => $this->saldo($dados['balance'] ?? null),
        ])->save();

        return true;
    }

    /**
     * Cria, liga (cartão manual do mesmo banco com o mesmo número) ou atualiza o cartão. O nome
     * só é definido ao criar (depois é editável). Cada dia só muda quando o banco manda a data;
     * mudou o fechamento, recalcula o mês das compras.
     *
     * @param array<string, mixed> $dados
     */
    private function cartao(Conexao $conexao, Banco $banco, string $pluggyId, array $dados): bool
    {
        /** @var array<string, mixed> $credito */
        $credito    = is_array($dados['creditData'] ?? null) ? $dados['creditData'] : [];
        $final      = $this->final($dados['number'] ?? null);
        $fechamento = $this->dia($credito['balanceCloseDate'] ?? null);
        $vencimento = $this->dia($credito['balanceDueDate'] ?? null);

        $cartao = Cartao::query()->where('pluggy_account_id', $pluggyId)->first()
            ?? ($final === null ? null : Cartao::query()
                ->where(['user_id' => $conexao->user_id, 'banco_id' => $banco->id])
                ->whereNull('pluggy_account_id')
                ->whereHas('finais', fn (Builder $query) => $query->where('final', $final))
                ->first());

        $cartao ??= new Cartao([
            'user_id'        => $conexao->user_id,
            'banco_id'       => $banco->id,
            'nome'           => $this->nomeLivre($conexao, $banco, $dados, $final),
            'dia_fechamento' => self::FECHAMENTO_PADRAO,
            'dia_vencimento' => self::VENCIMENTO_PADRAO,
        ]);

        $cartao->fill([
            'conexao_id'          => $conexao->id,
            'pluggy_account_id'   => $pluggyId,
            'limite'              => max(0, $this->centavos($credito['creditLimit'] ?? null)),
            'dia_fechamento'      => $fechamento ?? $cartao->dia_fechamento,
            'dia_vencimento'      => $vencimento ?? $cartao->dia_vencimento,
            'fechamento_do_banco' => $fechamento !== null || $cartao->fechamento_do_banco,
            'vencimento_do_banco' => $vencimento !== null || $cartao->vencimento_do_banco,
        ]);

        if ($cartao->dia_fechamento === $cartao->dia_vencimento) {
            $cartao->dia_vencimento = $cartao->dia_fechamento % 31 + 1;
        }

        $novo = !$cartao->exists;
        $cartao->save();

        if (!$novo && $cartao->wasChanged('dia_fechamento')) {
            $this->competencias->recalcularDoCartao($cartao);
        }

        if ($final !== null) {
            $cartao->finais()->firstOrCreate(['final' => $final], ['virtual' => false]);
        }

        return true;
    }

    /**
     * Nome do cartão (até 60), único entre os cartões do usuário no banco: repetido ganha o
     * número (ou um contador) no fim.
     *
     * @param array<string, mixed> $dados
     */
    private function nomeLivre(Conexao $conexao, Banco $banco, array $dados, ?string $final): string
    {
        $base  = trim($this->texto($dados['marketingName'] ?? null)) ?: trim($this->texto($dados['name'] ?? null)) ?: 'Cartão';
        $nome  = Str::limit($base, 60, '');
        $usado = fn (string $nome): bool => Cartao::query()
            ->where(['user_id' => $conexao->user_id, 'banco_id' => $banco->id, 'nome' => $nome])
            ->exists();

        for ($tentativa = 2; $usado($nome); $tentativa++) {
            $sufixo = $final !== null && $tentativa === 2 ? " {$final}" : " {$tentativa}";
            $nome   = Str::limit($base, 60 - mb_strlen($sufixo), '') . $sufixo;
        }

        return $nome;
    }

    /** Saldo da conta em centavos, dentro do limite do cadastro. */
    private function saldo(mixed $valor): int
    {
        $limite = Conta::LIMITE_SALDO;

        return max(-$limite, min($limite, $this->centavos($valor)));
    }

    /** A Pluggy manda reais com casas decimais (ex.: 21544.6); o Lupa guarda centavos. */
    private function centavos(mixed $valor): int
    {
        return is_numeric($valor) ? (int) round((float) $valor * 100) : 0;
    }

    /** Só os 4 últimos dígitos (a Pluggy manda "1234" ou "xxxx1234"); nunca o número inteiro. */
    private function final(mixed $numero): ?string
    {
        $digitos = (string) preg_replace('/\D/', '', $this->texto($numero));

        return strlen($digitos) >= 4 ? substr($digitos, -4) : null;
    }

    /** Dia do mês de uma data `yyyy-mm-dd` da Pluggy; ausente ou inválida → null. */
    private function dia(mixed $data): ?int
    {
        if (!is_string($data) || preg_match('/^\d{4}-\d{2}-\d{2}/', $data) !== 1) {
            return null;
        }

        return Carbon::parse(substr($data, 0, 10))->day;
    }

    private function texto(mixed $valor): string
    {
        return is_scalar($valor) ? (string) $valor : '';
    }
}
