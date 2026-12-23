<?php

namespace App\Actions\Painel;

use App\DTOs\Painel\{CartoesData, FiltroPainelData};
use App\Enums\Natureza;
use App\Exceptions\Domain\CartoesNaoEncontradosException;
use App\Models\{Cartao, CartaoFinal, Lancamento, User};
use App\Services\FaturaService;
use Illuminate\Support\Collection;

/**
 * @phpstan-import-type Numero from CartoesData
 * @phpstan-import-type Fatia from CartoesData
 * @phpstan-import-type Card from CartoesData
 */
final class CalcularCartoesAction
{
    /** Quantos números viram fatia no gráfico; o resto vai para "outros" (decisão 3 da 20). */
    private const int FATIAS_DE_NUMERO = 5;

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
            ->with('categoria')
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
     * @param  Collection<int, CartaoFinal>                                                                                                $finais   na ordem: físicos antes, depois pelo final
     * @param  int                                                                                                                       $emAberto tudo o que falta pagar hoje no cartão
     * @return Card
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

        $fatura   = array_sum($porNumero) + $semFinal;
        $comGasto = $this->numerosComGasto($finais, $porNumero, $fatura);

        return [
            'id'                   => $cartao->id,
            'nome'                 => $cartao->nome,
            'banco'                => (string) $cartao->getAttribute('banco_slug'),
            'final_principal'      => $finais->first(fn (CartaoFinal $final): bool => !$final->virtual)?->final,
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
            'finais'               => $comGasto,
            'fatias'               => $this->fatias($comGasto, $fatura, $semFinal),
        ];
    }

    /**
     * Só os números com gasto no mês (valor positivo), do maior para o menor; empate pelo final.
     *
     * @param  Collection<int, CartaoFinal> $finais
     * @param  array<int, int>              $porNumero id do número → gasto do mês
     * @return list<Numero>
     */
    private function numerosComGasto(Collection $finais, array $porNumero, int $fatura): array
    {
        $lista = [];

        foreach ($finais as $final) {
            $valor = $porNumero[$final->id] ?? 0;

            if ($valor <= 0) {
                continue;
            }

            $lista[] = [
                'id'                   => $final->id,
                'final'                => $final->final,
                'virtual'              => $final->virtual,
                'apelido'              => $final->apelido,
                'categoria'            => $final->categoria === null ? null : ['slug' => $final->categoria->slug, 'nome' => $final->categoria->nome],
                'valor'                => $valor,
                'percentual_da_fatura' => $fatura > 0 ? round(min(100, $valor / $fatura * 100), 1) : 0.0,
            ];
        }

        usort($lista, fn (array $a, array $b): int => [$b['valor'], $a['final']] <=> [$a['valor'], $b['final']]);

        return $lista;
    }

    /**
     * Fatias do gráfico "Gastos por cartão": com até um número com gasto, o cartão inteiro; senão
     * os 5 maiores, o resto somado em "outros" e as compras sem número numa fatia própria.
     *
     * @param  list<Numero> $numeros do maior para o menor
     * @return list<Fatia>
     */
    private function fatias(array $numeros, int $fatura, int $semFinal): array
    {
        if (count($numeros) <= 1) {
            return $fatura > 0 ? [['tipo' => 'cartao', 'final' => null, 'apelido' => null, 'virtual' => false, 'quantidade' => 1, 'valor' => $fatura]] : [];
        }

        $fatias = [];

        foreach (array_slice($numeros, 0, self::FATIAS_DE_NUMERO) as $numero) {
            $fatias[] = ['tipo' => 'final', 'final' => $numero['final'], 'apelido' => $numero['apelido'], 'virtual' => $numero['virtual'], 'quantidade' => 1, 'valor' => $numero['valor']];
        }

        $resto = array_slice($numeros, self::FATIAS_DE_NUMERO);

        if ($resto !== []) {
            $fatias[] = [
                'tipo'       => 'outros',
                'final'      => null,
                'apelido'    => null,
                'virtual'    => array_filter($resto, fn (array $numero): bool => !$numero['virtual']) === [],
                'quantidade' => count($resto),
                'valor'      => array_sum(array_column($resto, 'valor')),
            ];
        }

        if ($semFinal > 0) {
            $fatias[] = ['tipo' => 'sem_numero', 'final' => null, 'apelido' => null, 'virtual' => false, 'quantidade' => 1, 'valor' => $semFinal];
        }

        return $fatias;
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
