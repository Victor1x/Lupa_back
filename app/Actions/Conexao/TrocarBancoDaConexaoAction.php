<?php

namespace App\Actions\Conexao;

use App\Models\{Banco, Cartao, Conexao, Conta, Divida, Fatura, Investimento, Lancamento};
use App\Services\{CompetenciaService, ConexaoService};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Troca o banco do Lupa de uma conexão e leva junto o que veio dela (12.7, item d):
 * contas, cartões (com faturas e números), lançamentos, dívidas e investimentos.
 *
 * - Conta manual do mesmo tipo no banco novo é **ligada** (recebe o saldo e os ids da
 *   Pluggy), e a conta importada sai, sem duplicar.
 * - Cartão manual do banco novo com o mesmo número é **ligado**: as compras, as faturas e os
 *   números do cartão importado passam para ele.
 * - O banco criado só para o conector ("MeuPluggy") é apagado quando fica vazio.
 */
final class TrocarBancoDaConexaoAction
{
    public function __construct(
        private readonly ConexaoService $conexoes,
        private readonly CompetenciaService $competencias,
    ) {
    }

    public function execute(Conexao $conexao, Banco $novo): Conexao
    {
        $antigo = $conexao->banco;

        if ($antigo?->id === $novo->id) {
            return $conexao;
        }

        DB::transaction(function () use ($conexao, $antigo, $novo): void {
            if ($antigo !== null) {
                $this->moverContas($conexao, $novo);
                $this->moverCartoes($conexao, $novo);

                Lancamento::withTrashed()->where('conexao_id', $conexao->id)->update(['banco_id' => $novo->id]);
                Divida::withTrashed()->where('conexao_id', $conexao->id)->update(['banco_id' => $novo->id]);
                Investimento::withTrashed()->where('conexao_id', $conexao->id)->update(['banco_id' => $novo->id]);
            }

            $conexao->update(['banco_id' => $novo->id]);
            $conexao->setRelation('banco', $novo);

            if ($antigo !== null && $this->conexoes->ehBancoDoConector($antigo, $conexao)) {
                $this->apagarSeVazio($antigo);
            }
        });

        return $conexao;
    }

    private function moverContas(Conexao $conexao, Banco $novo): void
    {
        foreach (Conta::withTrashed()->where('conexao_id', $conexao->id)->get() as $importada) {
            $manual = Conta::query()
                ->where(['user_id' => $conexao->user_id, 'banco_id' => $novo->id, 'tipo' => $importada->tipo])
                ->whereNull('pluggy_account_id')
                ->first();

            if ($manual === null) {
                $importada->update(['banco_id' => $novo->id]);

                continue;
            }

            $ligacao = ['conexao_id' => $conexao->id, 'pluggy_account_id' => $importada->pluggy_account_id, 'saldo' => $importada->saldo];
            $importada->forceDelete();
            $manual->update($ligacao);
        }
    }

    private function moverCartoes(Conexao $conexao, Banco $novo): void
    {
        foreach (Cartao::query()->where('conexao_id', $conexao->id)->with('finais')->get() as $importado) {
            $finais = $importado->finais->pluck('final')->all();
            $manual = $finais === [] ? null : Cartao::query()
                ->where(['user_id' => $conexao->user_id, 'banco_id' => $novo->id])
                ->whereNull('pluggy_account_id')
                ->whereHas('finais', fn ($query) => $query->whereIn('final', $finais))
                ->first();

            if ($manual === null) {
                $importado->update(['banco_id' => $novo->id, 'nome' => $this->nomeLivre($importado, $novo)]);
                Lancamento::withTrashed()->where('cartao_id', $importado->id)->update(['banco_id' => $novo->id]);

                continue;
            }

            $this->juntar($importado, $manual, $novo);
        }
    }

    /** Passa compras, faturas e números do cartão importado para o manual, que fica ligado. */
    private function juntar(Cartao $importado, Cartao $manual, Banco $novo): void
    {
        foreach ($importado->finais as $final) {
            $doManual = $manual->finais()->where('final', $final->final)->first();

            if ($doManual === null) {
                $final->update(['cartao_id' => $manual->id]);

                continue;
            }

            Lancamento::withTrashed()->where('cartao_final_id', $final->id)->update(['cartao_final_id' => $doManual->id]);
            $final->delete();
        }

        Lancamento::withTrashed()->where('cartao_id', $importado->id)->update(['cartao_id' => $manual->id, 'banco_id' => $novo->id]);
        Lancamento::withTrashed()->where('fatura_cartao_id', $importado->id)->update(['fatura_cartao_id' => $manual->id]);

        $competenciasDoManual = $manual->faturas()->pluck('competencia')->all();
        Fatura::query()->where('cartao_id', $importado->id)->whereIn('competencia', $competenciasDoManual)->delete();
        Fatura::query()->where('cartao_id', $importado->id)->update(['cartao_id' => $manual->id]);

        $ligacao = $importado->only(['conexao_id', 'pluggy_account_id', 'limite', 'dia_fechamento', 'dia_vencimento', 'fechamento_do_banco', 'vencimento_do_banco']);
        $importado->delete();

        $manual->update($ligacao);

        // As compras do manual foram calculadas com os dias dele; as que vieram, com os do
        // importado. Com os dias do banco valendo agora, recalcula o mês de todas.
        $this->competencias->recalcularDoCartao($manual);
    }

    /** Nome do cartão único no banco novo: repetido ganha um contador no fim. */
    private function nomeLivre(Cartao $cartao, Banco $novo): string
    {
        $base  = $cartao->nome;
        $nome  = $base;
        $usado = fn (string $nome): bool => Cartao::query()
            ->where(['user_id' => $cartao->user_id, 'banco_id' => $novo->id, 'nome' => $nome])
            ->whereKeyNot($cartao->id)
            ->exists();

        for ($tentativa = 2; $usado($nome); $tentativa++) {
            $sufixo = " {$tentativa}";
            $nome   = Str::limit($base, 60 - mb_strlen($sufixo), '') . $sufixo;
        }

        return $nome;
    }

    /** Apaga o banco criado para o conector quando nada mais aponta para ele. */
    private function apagarSeVazio(Banco $banco): void
    {
        $emUso = Conta::withTrashed()->where('banco_id', $banco->id)->exists()
            || Cartao::query()->where('banco_id', $banco->id)->exists()
            || Lancamento::withTrashed()->where('banco_id', $banco->id)->exists()
            || Divida::withTrashed()->where('banco_id', $banco->id)->exists()
            || Investimento::withTrashed()->where('banco_id', $banco->id)->exists()
            || Conexao::withTrashed()->where('banco_id', $banco->id)->exists();

        if (!$emUso) {
            $banco->delete();
        }
    }
}
