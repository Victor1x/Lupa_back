<?php

namespace App\Actions\Painel;

use App\DTOs\Painel\{FiltroPainelData, GastosDoDiaData};
use App\Enums\{FiltroGrafico, Meio, Natureza};
use App\Models\{Lancamento, User};
use App\Services\LancamentoService;

final class ListarGastosDoDiaAction
{
    /**
     * Lançamentos daquele dia com a competência e o filtro do gráfico (A1, A2). Dia sem nada
     * volta com a lista vazia (decisão 2). Ordem: hora mais recente primeiro, sem hora no fim (A3).
     */
    public function execute(User $user, FiltroPainelData $periodo, FiltroGrafico $filtro, string $dia): GastosDoDiaData
    {
        $query = Lancamento::query()
            ->doUsuario($user)
            ->doBanco($periodo->bancoId)
            ->where('lancamentos.competencia', $periodo->mes)
            ->whereDate('lancamentos.data', $dia);

        $filtro->aplicar($query);

        $lancamentos = $query
            ->with(LancamentoService::RELACOES)
            ->orderByRaw('lancamentos.hora IS NULL')
            ->orderByDesc('lancamentos.hora')
            ->orderByDesc('lancamentos.id')
            ->get()
            ->all();

        $subtotais = [];

        foreach ($lancamentos as $lancamento) {
            $grupo             = $this->grupo($lancamento);
            $subtotais[$grupo] = ($subtotais[$grupo] ?? 0) + $lancamento->valor;
        }

        return new GastosDoDiaData(
            filtro: $filtro,
            dia: $dia,
            mes: $periodo->mes,
            banco: $periodo->bancoSlug,
            total: array_sum($subtotais),
            subtotais: array_map(
                fn (string $grupo, int $valor): array => ['grupo' => $grupo, 'valor' => $valor],
                array_map('strval', array_keys($subtotais)),
                array_values($subtotais),
            ),
            lancamentos: array_values($lancamentos),
        );
    }

    private function grupo(Lancamento $lancamento): string
    {
        return match (true) {
            $lancamento->natureza === Natureza::Gasto && $lancamento->meio === Meio::Cartao => 'Cartão de crédito',
            $lancamento->natureza === Natureza::Gasto                                       => 'Débito e Pix',
            $lancamento->natureza === Natureza::TransferenciaTerceiros                      => 'Transferência',
            $lancamento->natureza === Natureza::PagamentoFatura                             => 'Fatura paga',
            $lancamento->natureza === Natureza::Receita                                     => 'Receita',
            default                                                                         => 'Guardado',
        };
    }
}
