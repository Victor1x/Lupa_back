<?php

namespace App\Actions\Pluggy;

use App\Enums\{SituacaoInvestimento, TipoInvestimento};
use App\Exceptions\Domain\PluggyIndisponivelException;
use App\Models\{Conexao, Investimento};
use App\Services\{ConexaoService, PluggyService};
use Illuminate\Support\Facades\{DB, Log};
use Illuminate\Support\Str;

/**
 * Importa os investimentos da conexão (12.6).
 *
 * - Idempotente pelo id da Pluggy: sincronizar de novo atualiza os valores, sem duplicar.
 * - Valores em reais → centavos; vazio fica vazio (não vira zero).
 * - O banco é o da conexão (o de verdade no MeuPluggy, 12.7).
 * - Resgatado fica com situação "resgatado"; o que sumiu da Pluggy é apagado (soft delete)
 *   e volta se reaparecer.
 * - Investimento sem id ou sem nome é ignorado e vai para o log.
 */
final class ImportarInvestimentosDaPluggyAction
{
    public function __construct(
        private readonly PluggyService $pluggy,
        private readonly ConexaoService $conexoes,
    ) {
    }

    /**
     * @return array{importados: int, atualizados: int, ignorados: int, removidos: int}
     *
     * @throws PluggyIndisponivelException
     */
    public function execute(Conexao $conexao): array
    {
        $investimentos = $this->pluggy->investimentos($conexao->pluggy_item_id);

        return DB::transaction(function () use ($conexao, $investimentos): array {
            $contagem = ['importados' => 0, 'atualizados' => 0, 'ignorados' => 0, 'removidos' => 0];
            $vistos   = [];

            foreach ($investimentos as $dados) {
                $id   = Str::lower($this->texto($dados['id'] ?? null));
                $nome = trim($this->texto($dados['name'] ?? null));

                if ($id === '' || $nome === '') {
                    $contagem['ignorados']++;
                    Log::info('Pluggy: investimento não importado.', ['conexao_id' => $conexao->id]);

                    continue;
                }

                $vistos[] = $id;
                $contagem[$this->gravar($conexao, $id, $nome, $dados)]++;
            }

            $contagem['removidos'] = Investimento::query()
                ->where('conexao_id', $conexao->id)
                ->whereNotIn('pluggy_investment_id', $vistos)
                ->get()
                ->each(fn (Investimento $investimento) => $investimento->delete())
                ->count();

            return $contagem;
        });
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return 'importados'|'atualizados'
     */
    private function gravar(Conexao $conexao, string $id, string $nome, array $dados): string
    {
        $investimento = Investimento::withTrashed()->where('pluggy_investment_id', $id)->first();
        $novo         = $investimento === null;

        $investimento ??= new Investimento([
            'user_id'              => $conexao->user_id,
            'banco_id'             => $this->conexoes->bancoParaImportar($conexao)->id,
            'pluggy_investment_id' => $id,
        ]);

        if ($investimento->trashed()) {
            $investimento->restore();
        }

        $investimento->fill([...$this->campos($nome, $dados), 'conexao_id' => $conexao->id])->save();

        return $novo ? 'importados' : 'atualizados';
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    private function campos(string $nome, array $dados): array
    {
        $impostos     = $this->centavosOuNulo($dados['taxes'] ?? null);
        $impostosDois = $this->centavosOuNulo($dados['taxes2'] ?? null);
        $instituicao  = is_array($dados['institution'] ?? null) ? $this->texto($dados['institution']['name'] ?? null) : '';

        return [
            'nome'               => Str::limit($nome, 160, ''),
            'tipo'               => TipoInvestimento::daPluggy($this->texto($dados['type'] ?? null)),
            'subtipo'            => $this->textoOuNulo($dados['subtype'] ?? null, 40),
            'codigo'             => $this->textoOuNulo($dados['code'] ?? null, 40),
            'saldo'              => $this->centavosOuNulo($dados['balance'] ?? null) ?? 0,
            'valor_aplicado'     => $this->centavosOuNulo($dados['amountOriginal'] ?? null),
            'rendimento'         => $this->centavosOuNulo($dados['amountProfit'] ?? null),
            'disponivel_resgate' => $this->centavosOuNulo($dados['amountWithdrawal'] ?? null),
            'impostos'           => $impostos === null && $impostosDois === null ? null : (int) $impostos + (int) $impostosDois,
            'indexador'          => $this->textoOuNulo($dados['rateType'] ?? null, 20),
            'taxa'               => $this->percentual($dados['rate'] ?? null),
            'taxa_fixa_anual'    => $this->percentual($dados['fixedAnnualRate'] ?? null),
            'rentabilidade_12m'  => $this->percentual($dados['lastTwelveMonthsRate'] ?? null),
            'vencimento'         => $this->data($dados['dueDate'] ?? null),
            'data_aplicacao'     => $this->data($dados['purchaseDate'] ?? null),
            'situacao'           => SituacaoInvestimento::daPluggy($this->textoOuNulo($dados['status'] ?? null, 20)),
            'instituicao'        => $instituicao === '' ? null : Str::limit($instituicao, 120, ''),
            'cotado_em'          => $this->data($dados['date'] ?? null),
        ];
    }

    /** A Pluggy manda reais com casas decimais; o Lupa guarda centavos. Vazio → null. */
    private function centavosOuNulo(mixed $valor): ?int
    {
        return is_numeric($valor) ? (int) round((float) $valor * 100) : null;
    }

    /** Percentual com até 4 casas, dentro do que a coluna aceita; vazio → null. */
    private function percentual(mixed $valor): ?float
    {
        return is_numeric($valor) ? max(-9999.9999, min(9999.9999, round((float) $valor, 4))) : null;
    }

    /** Data `yyyy-mm-dd` do começo de um texto da Pluggy; ausente ou inválida → null. */
    private function data(mixed $valor): ?string
    {
        $texto = $this->texto($valor);

        return preg_match('/^\d{4}-\d{2}-\d{2}/', $texto) === 1 ? substr($texto, 0, 10) : null;
    }

    private function textoOuNulo(mixed $valor, int $limite): ?string
    {
        $texto = trim($this->texto($valor));

        return $texto === '' ? null : Str::limit($texto, $limite, '');
    }

    private function texto(mixed $valor): string
    {
        return is_scalar($valor) ? (string) $valor : '';
    }
}
