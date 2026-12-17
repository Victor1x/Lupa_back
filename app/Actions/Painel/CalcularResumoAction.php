<?php

namespace App\Actions\Painel;

use App\DTOs\Painel\{FiltroPainelData, ResumoData};
use App\Enums\{Meio, Natureza};
use App\Exceptions\Domain\LancamentosNaoEncontradosException;
use App\Models\{Conta, Lancamento, User};
use Illuminate\Support\Collection;

final class CalcularResumoAction
{
    public function execute(User $user, FiltroPainelData $filtro): ResumoData
    {
        /** @var Collection<int, object{natureza: string, meio: string, total: int|string, quantidade: int|string}> $linhas */
        $linhas = Lancamento::query()
            ->doUsuario($user)
            ->doBanco($filtro->bancoId)
            ->where('lancamentos.competencia', $filtro->mes)
            ->groupBy('natureza', 'meio')
            ->select('natureza', 'meio')
            ->selectRaw('SUM(valor) as total, COUNT(*) as quantidade')
            ->toBase()
            ->get();

        if ($linhas->isEmpty()) {
            throw new LancamentosNaoEncontradosException();
        }

        $saldoTotal = (int) Conta::query()
            ->doUsuario($user)
            ->doBanco($filtro->bancoId)
            ->sum('saldo');

        $gastos = $linhas->where('natureza', Natureza::Gasto->value);

        return new ResumoData(
            mes: $filtro->mes,
            banco: $filtro->bancoSlug,
            gastos: $this->soma($gastos),
            gastosCartao: $this->soma($gastos->where('meio', Meio::Cartao->value)),
            // Débito, pix, boleto e outro: o mesmo que o filtro "debito" do gráfico mensal.
            gastosForaCartao: $this->soma($gastos->where('meio', '!=', Meio::Cartao->value)),
            transferencias: $this->soma($linhas->where('natureza', Natureza::TransferenciaTerceiros->value)),
            qtdTransferencias: (int) $linhas
                ->where('natureza', Natureza::TransferenciaTerceiros->value)
                ->sum(fn (object $linha): int => (int) $linha->quantidade),
            guardado: $this->soma($linhas->filter(
                fn (object $linha): bool => Natureza::from($linha->natureza)->ehGuardado(),
            )),
            faturasPagas: $this->soma($linhas->where('natureza', Natureza::PagamentoFatura->value)),
            receitas: $this->soma($linhas->where('natureza', Natureza::Receita->value)),
            saldoTotal: $saldoTotal,
        );
    }

    /**
     * @param Collection<int, object{natureza: string, meio: string, total: int|string, quantidade: int|string}> $linhas
     */
    private function soma(Collection $linhas): int
    {
        return (int) $linhas->sum(fn (object $linha): int => (int) $linha->total);
    }
}
