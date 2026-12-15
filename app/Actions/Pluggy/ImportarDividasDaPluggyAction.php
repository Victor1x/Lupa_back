<?php

namespace App\Actions\Pluggy;

use App\Exceptions\Domain\PluggyIndisponivelException;
use App\Models\{Conexao, Divida};
use App\Services\{ConexaoService, PluggyService};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Importa os empréstimos e financiamentos da conexão como dívidas (12.4).
 *
 * - Viram dívida: empréstimo, financiamento e parcelamento de fatura; cheque especial não
 *   (já aparece como saldo negativo da conta).
 * - Idempotente pelo id do contrato; a descrição não é sobrescrita (você pode ter renomeado).
 * - Dívida digitada à mão no mesmo banco, com o mesmo total, é ligada em vez de duplicada.
 * - Sem saldo devedor informado, o contrato não é importado.
 * - Apagada por você não volta; contrato que sumiu da Pluggy: a dívida fica e é desligada.
 */
final class ImportarDividasDaPluggyAction
{
    /** Tipos de contrato (`kind`) que viram dívida (decisão 5). */
    public const array TIPOS = ['LOAN', 'FINANCING', 'INVOICE_FINANCING'];

    public function __construct(
        private readonly PluggyService $pluggy,
        private readonly ConexaoService $conexoes,
    ) {
    }

    /**
     * @return array{importadas: int, ligadas: int, atualizadas: int, ignoradas: int, desligadas: int}
     *
     * @throws PluggyIndisponivelException
     */
    public function execute(Conexao $conexao): array
    {
        $emprestimos = $this->pluggy->emprestimos($conexao->pluggy_item_id);

        return DB::transaction(function () use ($conexao, $emprestimos): array {
            $contagem = ['importadas' => 0, 'ligadas' => 0, 'atualizadas' => 0, 'ignoradas' => 0, 'desligadas' => 0];
            $vistos   = [];

            foreach ($emprestimos as $emprestimo) {
                $dados = $this->dados($emprestimo);
                $id    = $this->texto($emprestimo['id'] ?? null);

                if ($id === '' || $dados === null || !in_array($this->texto($emprestimo['kind'] ?? null), self::TIPOS, true)) {
                    $contagem['ignoradas']++;

                    continue;
                }

                $vistos[] = $id;
                $contagem[$this->gravar($conexao, $id, $emprestimo, $dados)]++;
            }

            $contagem['desligadas'] = Divida::withTrashed()
                ->where('conexao_id', $conexao->id)
                ->whereNotIn('pluggy_loan_id', $vistos)
                ->update(['conexao_id' => null, 'pluggy_loan_id' => null]);

            return $contagem;
        });
    }

    /**
     * @param  array<string, mixed>  $emprestimo
     * @param  array{total: int, restante: int, parcela: int, parcelas_restantes: int, dia_vencimento: int}  $dados
     * @return 'importadas'|'ligadas'|'atualizadas'|'ignoradas'
     */
    private function gravar(Conexao $conexao, string $id, array $emprestimo, array $dados): string
    {
        $divida = Divida::withTrashed()->where('pluggy_loan_id', $id)->first();

        if ($divida !== null) {
            if ($divida->trashed()) {
                return 'ignoradas';
            }

            $divida->update($dados);

            return 'atualizadas';
        }

        $banco  = $this->conexoes->bancoParaImportar($conexao);
        $manual = Divida::query()
            ->where('user_id', $conexao->user_id)
            ->where('banco_id', $banco->id)
            ->where('total', $dados['total'])
            ->whereNull('pluggy_loan_id')
            ->first();

        if ($manual !== null) {
            $manual->update([...$dados, 'conexao_id' => $conexao->id, 'pluggy_loan_id' => $id]);

            return 'ligadas';
        }

        Divida::query()->create([
            ...$dados,
            'user_id'        => $conexao->user_id,
            'banco_id'       => $banco->id,
            'conexao_id'     => $conexao->id,
            'pluggy_loan_id' => $id,
            'descricao'      => $this->descricaoLivre($conexao, $emprestimo),
        ]);

        return 'importadas';
    }

    /**
     * Valores do contrato no formato da dívida, ou null quando o banco não manda o saldo.
     *
     * @param  array<string, mixed>  $emprestimo
     * @return array{total: int, restante: int, parcela: int, parcelas_restantes: int, dia_vencimento: int}|null
     */
    private function dados(array $emprestimo): ?array
    {
        $pagamentos = is_array($emprestimo['payments'] ?? null) ? $emprestimo['payments'] : [];
        $parcelas   = is_array($emprestimo['installments'] ?? null) ? $emprestimo['installments'] : [];

        if (!is_numeric($pagamentos['contractOutstandingBalance'] ?? null)) {
            return null;
        }

        $restante = $this->centavos($pagamentos['contractOutstandingBalance']);
        $total    = max($this->centavos($emprestimo['contractAmount'] ?? 0), $restante);

        if ($total <= 0) {
            return null;
        }

        $faltam  = $restante > 0 ? max(1, (int) ($parcelas['dueInstallments'] ?? 0)) : 0;
        $parcela = $this->ultimoPagamento($pagamentos['releases'] ?? null)
            ?? (int) ceil($restante / max(1, $faltam));

        return [
            'total'              => $total,
            'restante'           => $restante,
            'parcela'            => max(1, $parcela),
            'parcelas_restantes' => min($faltam, 600),
            'dia_vencimento'     => $this->dia($emprestimo['firstInstallmentDueDate'] ?? null)
                ?? $this->dia($emprestimo['dueDate'] ?? null)
                ?? 10,
        ];
    }

    /** Valor do pagamento mais recente (`releases`), em centavos; sem pagamento, null. */
    private function ultimoPagamento(mixed $pagamentos): ?int
    {
        $ultimo = null;

        foreach (is_array($pagamentos) ? $pagamentos : [] as $pagamento) {
            if (!is_array($pagamento) || !is_numeric($pagamento['paidAmount'] ?? null)) {
                continue;
            }

            $data = $this->texto($pagamento['paidDate'] ?? null);

            if ($ultimo === null || $data >= $ultimo['data']) {
                $ultimo = ['data' => $data, 'valor' => $this->centavos($pagamento['paidAmount'])];
            }
        }

        return $ultimo === null || $ultimo['valor'] <= 0 ? null : $ultimo['valor'];
    }

    /**
     * Nome do produto; repetido com outra dívida sua ganha o número do contrato no fim.
     *
     * @param array<string, mixed> $emprestimo
     */
    private function descricaoLivre(Conexao $conexao, array $emprestimo): string
    {
        $nome = Str::limit(trim($this->texto($emprestimo['productName'] ?? null)) ?: 'Empréstimo', 80, '');

        $repetida = Divida::query()->where('user_id', $conexao->user_id)->where('descricao', $nome)->exists();

        if (!$repetida) {
            return $nome;
        }

        $contrato = $this->texto($emprestimo['contractNumber'] ?? null) ?: Str::limit($this->texto($emprestimo['id'] ?? null), 8, '');
        $sufixo   = ' ' . Str::limit($contrato, 20, '');

        return Str::limit($nome, 80 - mb_strlen($sufixo), '') . $sufixo;
    }

    /** Dia do mês de uma data (`YYYY-MM-DD…`), ou null. */
    private function dia(mixed $valor): ?int
    {
        $texto = $this->texto($valor);

        return preg_match('/^\d{4}-\d{2}-\d{2}/', $texto) === 1 ? CarbonImmutable::parse(substr($texto, 0, 10))->day : null;
    }

    private function centavos(mixed $valor): int
    {
        return is_numeric($valor) ? max(0, (int) round((float) $valor * 100)) : 0;
    }

    private function texto(mixed $valor): string
    {
        return is_scalar($valor) ? (string) $valor : '';
    }
}
