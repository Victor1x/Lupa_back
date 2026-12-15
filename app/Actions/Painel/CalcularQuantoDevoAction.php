<?php

namespace App\Actions\Painel;

use App\DTOs\Painel\{FiltroBancoData, QuantoDevoData};
use App\Enums\Natureza;
use App\Exceptions\Domain\NadaEmAbertoException;
use App\Models\{Cartao, Divida, Lancamento, User};
use App\Services\{DividaService, FaturaService};
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

final class CalcularQuantoDevoAction
{
    public function __construct(
        private FaturaService $faturas,
        private DividaService $dividas,
    ) {
    }

    public function execute(User $user, FiltroBancoData $filtro): QuantoDevoData
    {
        $hoje = $this->faturas->hoje();

        $cartoes = Cartao::query()
            ->where('cartoes.user_id', $user->id)
            ->when($filtro->bancoId !== null, fn ($query) => $query->where('cartoes.banco_id', $filtro->bancoId))
            ->join('bancos', 'bancos.id', '=', 'cartoes.banco_id')
            ->select('cartoes.*', 'bancos.slug as banco_slug')
            ->get();

        $faturas = $this->faturas->emAberto($user, $cartoes, $hoje);
        $dividas = $this->dividasEmAberto($user, $filtro->bancoId, $hoje);

        if ($faturas === [] && $dividas === []) {
            throw new NadaEmAbertoException();
        }

        $parcelamentos = $this->parcelamentos($user, array_keys($faturas), $faturas);

        $resultado = $cartoes
            ->filter(fn (Cartao $cartao): bool => isset($faturas[$cartao->id]))
            ->map(fn (Cartao $cartao): array => [
                'id'            => $cartao->id,
                'nome'          => $cartao->nome,
                'banco'         => (string) $cartao->getAttribute('banco_slug'),
                'em_aberto'     => array_sum(array_column($faturas[$cartao->id], 'restante')),
                'faturas'       => array_map(fn (array $fatura): array => [...$fatura, 'situacao' => $fatura['situacao']->value], $faturas[$cartao->id]),
                'parcelamentos' => $parcelamentos[$cartao->id] ?? [],
            ])
            ->sortBy([
                fn (array $a, array $b): int => $a['faturas'][0]['vencimento'] <=> $b['faturas'][0]['vencimento'],
                fn (array $a, array $b): int => $a['nome'] <=> $b['nome'],
            ]);

        $cards               = array_values($resultado->all());
        $totalFaturas        = array_sum(array_column($cards, 'em_aberto'));
        $totalDividas        = array_sum(array_column($dividas, 'restante'));
        $pagamentosSemFatura = $this->pagamentosSemFatura($user, $filtro->bancoId, $hoje);

        return new QuantoDevoData(
            hoje: $hoje->toDateString(),
            banco: $filtro->bancoSlug,
            total: $totalFaturas + $totalDividas,
            totalFaturas: $totalFaturas,
            totalDividas: $totalDividas,
            pagamentosSemFatura: $pagamentosSemFatura,
            aviso: match (true) {
                $pagamentosSemFatura === 0 => null,
                $pagamentosSemFatura === 1 => '1 pagamento de fatura sem a fatura indicada',
                default                    => "{$pagamentosSemFatura} pagamentos de fatura sem a fatura indicada",
            },
            cartoes: $cards,
            dividas: $dividas,
        );
    }

    /**
     * Dívidas com saldo devedor, do próximo vencimento ao mais distante.
     *
     * @return list<array{id: int, descricao: string, banco: string, total: int, restante: int, parcela: int, parcelas_restantes: int, dia_vencimento: int, proximo_vencimento: string, percentual_pago: float}>
     */
    private function dividasEmAberto(User $user, ?int $bancoId, CarbonImmutable $hoje): array
    {
        $dividas = Divida::query()
            ->doUsuario($user)
            ->doBanco($bancoId)
            ->where('dividas.restante', '>', 0)
            ->join('bancos', 'bancos.id', '=', 'dividas.banco_id')
            ->select('dividas.*', 'bancos.slug as banco_slug')
            ->get()
            ->map(fn (Divida $divida): array => [
                'id'                 => $divida->id,
                'descricao'          => $divida->descricao,
                'banco'              => (string) $divida->getAttribute('banco_slug'),
                'total'              => $divida->total,
                'restante'           => $divida->restante,
                'parcela'            => $divida->parcela,
                'parcelas_restantes' => $divida->parcelas_restantes,
                'dia_vencimento'     => $divida->dia_vencimento,
                'proximo_vencimento' => $this->dividas->proximoVencimento($divida, $hoje)->toDateString(),
                'percentual_pago'    => $this->dividas->percentualPago($divida),
            ])
            ->sortBy([
                fn (array $a, array $b): int => $a['proximo_vencimento'] <=> $b['proximo_vencimento'],
                fn (array $a, array $b): int => $a['descricao'] <=> $b['descricao'],
            ]);

        return array_values($dividas->all());
    }

    /**
     * Compras parceladas com parcela em fatura não paga, por cartão.
     *
     * @param  list<int>                                                  $idsDosCartoes
     * @param  array<int, list<array{competencia: string, restante: int}>> $faturas
     * @return array<int, list<array{descricao: string, valor_parcela: int, parcelas: int, parcelas_restantes: int, restante: int}>>
     */
    private function parcelamentos(User $user, array $idsDosCartoes, array $faturas): array
    {
        /** @var Collection<int, object{parcelamento: string, cartao_id: int|string, competencia: string, descricao: string, valor: int|string, parcela: int|string, parcelas: int|string}> $parcelas */
        $parcelas = Lancamento::query()
            ->doUsuario($user)
            ->whereIn('lancamentos.cartao_id', $idsDosCartoes)
            ->whereNotNull('lancamentos.parcelamento')
            ->where('lancamentos.natureza', Natureza::Gasto)
            ->orderBy('lancamentos.parcela')
            ->select('parcelamento', 'cartao_id', 'competencia', 'descricao', 'valor', 'parcela', 'parcelas')
            ->toBase()
            ->get();

        $resultado = [];

        foreach ($parcelas->groupBy('parcelamento') as $grupo) {
            $primeira     = $grupo->firstOrFail();
            $ultima       = $grupo->reverse()->firstOrFail();
            $cartaoId     = (int) $primeira->cartao_id;
            $competencias = array_column($faturas[$cartaoId] ?? [], 'competencia');
            $emAberto     = $grupo->filter(fn (object $parcela): bool => in_array($parcela->competencia, $competencias, true));

            if ($emAberto->isEmpty()) {
                continue;
            }

            $resultado[$cartaoId][] = [
                'descricao'          => $primeira->descricao,
                'valor_parcela'      => (int) $ultima->valor,
                'parcelas'           => (int) $primeira->parcelas,
                'parcelas_restantes' => $emAberto->count(),
                'restante'           => (int) $emAberto->sum(fn (object $parcela): int => (int) $parcela->valor),
            ];
        }

        foreach ($resultado as $cartaoId => $lista) {
            usort($lista, fn (array $a, array $b): int => $a['descricao'] <=> $b['descricao']);
            $resultado[$cartaoId] = $lista;
        }

        return $resultado;
    }

    /** Pagamentos de fatura sem a fatura indicada, desde o 1º dia do mês anterior. */
    private function pagamentosSemFatura(User $user, ?int $bancoId, CarbonImmutable $hoje): int
    {
        return Lancamento::query()
            ->doUsuario($user)
            ->doBanco($bancoId)
            ->where('lancamentos.natureza', Natureza::PagamentoFatura)
            ->whereNull('lancamentos.fatura_cartao_id')
            ->where('lancamentos.data', '>=', $hoje->startOfMonth()->subMonthNoOverflow()->toDateString())
            ->count();
    }
}
