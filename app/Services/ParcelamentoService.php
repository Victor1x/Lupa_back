<?php

namespace App\Services;

use App\Enums\{Meio, Natureza};
use App\Models\Lancamento;
use Carbon\{CarbonImmutable, CarbonInterface};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Compra parcelada no cartão: um lançamento por parcela, no mês da sua fatura.
 */
final class ParcelamentoService
{
    public const int MINIMO = 2;

    public const int MAXIMO = 48;

    /**
     * Divide o total em parcelas (centavos; o resto vai para a 1ª) e dá a data de cada uma:
     * data da compra + (i − 1) meses, sem pular mês (31/01 → 28/02).
     *
     * @return list<array{parcela: int, valor: int, data: string}>
     */
    public function planejar(int $total, int $parcelas, CarbonInterface $data): array
    {
        if ($parcelas < self::MINIMO || $parcelas > self::MAXIMO) {
            throw new \InvalidArgumentException('O número de parcelas vai de ' . self::MINIMO . ' a ' . self::MAXIMO . '.');
        }

        $base   = intdiv($total, $parcelas);
        $resto  = $total - $base * $parcelas;
        $inicio = CarbonImmutable::parse($data->toDateString());
        $plano  = [];

        for ($i = 1; $i <= $parcelas; $i++) {
            $plano[] = [
                'parcela' => $i,
                'valor'   => $i === 1 ? $base + $resto : $base,
                'data'    => $inicio->addMonthsNoOverflow($i - 1)->toDateString(),
            ];
        }

        return $plano;
    }

    /**
     * Cria as parcelas de uma compra no cartão. `$dados['valor']` é o total da compra.
     * Com `$parcelamento`, usa esse uuid (refazer uma compra); sem, gera um novo.
     *
     * @param  array{user_id: int, banco_id: int, cartao_id?: ?int, cartao_final_id?: ?int, categoria_id?: ?int, descricao: string, valor: int, data: string, hora?: ?string} $dados
     * @return list<Lancamento>
     */
    public function parcelar(array $dados, int $parcelas, ?string $parcelamento = null): array
    {
        if (($dados['cartao_id'] ?? null) === null && ($dados['cartao_final_id'] ?? null) === null) {
            throw new \InvalidArgumentException('Compra parcelada precisa de um cartão.');
        }

        $plano = $this->planejar($dados['valor'], $parcelas, CarbonImmutable::parse($dados['data']));
        $parcelamento ??= (string) Str::uuid();

        return DB::transaction(fn (): array => array_map(
            fn (array $parcela): Lancamento => Lancamento::query()->create([
                ...$dados,
                'meio'         => Meio::Cartao,
                'natureza'     => Natureza::Gasto,
                'valor'        => $parcela['valor'],
                'data'         => $parcela['data'],
                'parcelamento' => $parcelamento,
                'parcela'      => $parcela['parcela'],
                'parcelas'     => $parcelas,
            ]),
            $plano,
        ));
    }

    /**
     * Refaz uma compra: apaga (soft delete) as parcelas atuais e cria o novo plano com o mesmo uuid.
     * Tudo numa transação: se o novo plano falhar, as parcelas antigas continuam.
     *
     * @param  array{user_id: int, banco_id: int, cartao_id?: ?int, cartao_final_id?: ?int, categoria_id?: ?int, descricao: string, valor: int, data: string, hora?: ?string} $dados
     * @return list<Lancamento>
     */
    public function replanejar(string $parcelamento, array $dados, int $parcelas): array
    {
        return DB::transaction(function () use ($parcelamento, $dados, $parcelas): array {
            Lancamento::query()->where('parcelamento', $parcelamento)->get()->each->delete();

            return $this->parcelar($dados, $parcelas, $parcelamento);
        });
    }
}
