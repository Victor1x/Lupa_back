<?php

namespace App\Actions\Painel;

use App\DTOs\Painel\{CartoesData, FiltroPainelData};
use App\Enums\Natureza;
use App\Exceptions\Domain\CartoesNaoEncontradosException;
use App\Models\{Cartao, CartaoFinal, Lancamento, User};
use App\Services\FaturaService;
use Illuminate\Support\Collection;

final class CalcularCartoesAction
{
    public function __construct(private FaturaService $faturas)
    {
    }

    public function execute(User $user, FiltroPainelData $filtro): CartoesData
    {
        /** @var Collection<int, object{cartao_id: int|string, cartao_final_id: int|string|null, valor: int|string, quantidade: int|string}> $somas */
        $somas = Lancamento::query()
            ->doUsuario($user)
            ->doBanco($filtro->bancoId)
            ->whereNotNull('lancamentos.cartao_id')
            ->where('lancamentos.competencia', $filtro->mes)
            ->where('lancamentos.natureza', Natureza::Gasto)
            ->groupBy('lancamentos.cartao_id', 'lancamentos.cartao_final_id')
            ->select('lancamentos.cartao_id', 'lancamentos.cartao_final_id')
            ->selectRaw('SUM(lancamentos.valor) as valor, COUNT(*) as quantidade')
            ->toBase()
            ->get();

        if ($somas->isEmpty()) {
            throw new CartoesNaoEncontradosException();
        }

        $idsDosCartoes = $somas->pluck('cartao_id')->map(fn (int|string $id): int => (int) $id)->unique()->values();

        $cartoes = Cartao::query()
            ->whereIn('cartoes.id', $idsDosCartoes)
            ->join('bancos', 'bancos.id', '=', 'cartoes.banco_id')
            ->orderBy('bancos.nome')
            ->orderBy('cartoes.nome')
            ->select('cartoes.*', 'bancos.slug as banco_slug')
            ->get();

        $finais = CartaoFinal::query()
            ->whereIn('cartao_id', $idsDosCartoes)
            ->orderBy('virtual')
            ->orderBy('final')
            ->get()
            ->groupBy('cartao_id');

        $emAberto = array_map(
            fn (array $faturas): int => array_sum(array_column($faturas, 'restante')),
            $this->faturas->emAberto($user, $cartoes, $this->faturas->hoje()),
        );

        $resultado = array_values($cartoes
            ->map(fn (Cartao $cartao): array => $this->card(
                $cartao,
                $somas->filter(fn (object $soma): bool => (int) $soma->cartao_id === $cartao->id),
                $finais->get($cartao->id, collect()),
                $emAberto[$cartao->id] ?? 0,
            ))
            ->all());

        return new CartoesData(
            mes: $filtro->mes,
            banco: $filtro->bancoSlug,
            totalFaturas: array_sum(array_column($resultado, 'fatura')),
            cartoes: $resultado,
        );
    }

    /**
     * @param  Collection<int, object{cartao_id: int|string, cartao_final_id: int|string|null, valor: int|string, quantidade: int|string}> $somas
     * @param  Collection<int, CartaoFinal>                                                                                                $finais
     * @param  int                                                                                                                       $emAberto tudo o que falta pagar hoje no cartão
     * @return array{id: int, nome: string, banco: string, limite: int, dia_fechamento: int, dia_vencimento: int, fatura: int, em_aberto: int, disponivel: int, uso_limite: float, sem_final: int, sem_final_quantidade: int, aviso: ?string, finais: list<array{final: string, virtual: bool, apelido: ?string, valor: int}>}
     */
    private function card(Cartao $cartao, Collection $somas, Collection $finais, int $emAberto): array
    {
        $porNumero          = [];
        $semFinal           = 0;
        $semFinalQuantidade = 0;

        foreach ($somas as $soma) {
            if ($soma->cartao_final_id === null) {
                $semFinal += (int) $soma->valor;
                $semFinalQuantidade += (int) $soma->quantidade;

                continue;
            }

            $porNumero[(int) $soma->cartao_final_id] = (int) $soma->valor;
        }

        $fatura = array_sum($porNumero) + $semFinal;

        return [
            'id'                   => $cartao->id,
            'nome'                 => $cartao->nome,
            'banco'                => (string) $cartao->getAttribute('banco_slug'),
            'limite'               => $cartao->limite,
            'dia_fechamento'       => $cartao->dia_fechamento,
            'dia_vencimento'       => $cartao->dia_vencimento,
            'fatura'               => $fatura,
            'em_aberto'            => $emAberto,
            'disponivel'           => $this->disponivel($cartao->limite, $emAberto),
            'uso_limite'           => $this->usoDoLimite($cartao->limite, $emAberto),
            'sem_final'            => $semFinal,
            'sem_final_quantidade' => $semFinalQuantidade,
            'aviso'                => $this->aviso($semFinalQuantidade),
            'finais'               => array_values($finais
                ->map(fn (CartaoFinal $final): array => [
                    'final'   => $final->final,
                    'virtual' => $final->virtual,
                    'apelido' => $final->apelido,
                    'valor'   => $porNumero[$final->id] ?? 0,
                ])
                ->all()),
        ];
    }

    /** Limite livre, entre 0 e o limite: o que falta pagar (faturas futuras e parcelas incluídas) consome o limite. */
    private function disponivel(int $limite, int $emAberto): int
    {
        return max(0, $limite - max(0, $emAberto));
    }

    /** Percentual do limite usado pelo que falta pagar, com uma casa, entre 0 e 100. */
    private function usoDoLimite(int $limite, int $emAberto): float
    {
        if ($limite <= 0) {
            return $emAberto > 0 ? 100.0 : 0.0;
        }

        return round(min(100, max(0, $emAberto / $limite * 100)), 1);
    }

    private function aviso(int $quantidade): ?string
    {
        return match (true) {
            $quantidade === 0 => null,
            $quantidade === 1 => '1 compra sem o número do cartão',
            default           => "{$quantidade} compras sem o número do cartão",
        };
    }
}
