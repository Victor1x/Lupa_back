<?php

namespace Database\Factories;

use App\Enums\{Meio, Natureza};
use App\Models\{Banco, Cartao, CartaoFinal, Categoria, Lancamento, User};
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A competência não vem da factory: o model calcula ao salvar.
 *
 * @extends Factory<Lancamento>
 */
class LancamentoFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id'            => User::factory(),
            'banco_id'           => Banco::factory(),
            'cartao_id'          => null,
            'cartao_final_id'    => null,
            'categoria_id'       => null,
            'parcelamento'       => null,
            'parcela'            => null,
            'parcelas'           => null,
            'fatura_cartao_id'   => null,
            'fatura_competencia' => null,
            'natureza'           => Natureza::Gasto,
            'meio'               => Meio::Pix,
            'descricao'          => fake()->words(2, true),
            'valor'              => fake()->numberBetween(100, 100_000),
            'data'               => '2026-12-10',
            'hora'               => null,
        ];
    }

    public function gasto(): static
    {
        return $this->state(['natureza' => Natureza::Gasto]);
    }

    /** Compra no cartão: usa o banco e o usuário do cartão. */
    public function noCartao(Cartao $cartao): static
    {
        return $this->state([
            'meio'      => Meio::Cartao,
            'cartao_id' => $cartao->id,
            'banco_id'  => $cartao->banco_id,
            'user_id'   => $cartao->user_id,
        ]);
    }

    /** Compra no cartão feita com um número (físico ou virtual) desse cartão. */
    public function comFinal(CartaoFinal $final): static
    {
        return $this->noCartao($final->cartao)->state(['cartao_final_id' => $final->id]);
    }

    /** Gasto numa categoria; `null` deixa sem categoria. */
    public function daCategoria(?Categoria $categoria): static
    {
        return $this->state(['categoria_id' => $categoria?->id]);
    }

    public function estorno(int $valor = 5000): static
    {
        return $this->state(['natureza' => Natureza::Gasto, 'valor' => -abs($valor)]);
    }

    public function receita(): static
    {
        return $this->state(['natureza' => Natureza::Receita]);
    }

    public function transferencia(): static
    {
        return $this->state(['natureza' => Natureza::TransferenciaTerceiros]);
    }

    public function guardado(): static
    {
        return $this->state(['natureza' => Natureza::Aplicacao]);
    }

    public function pagamentoFatura(): static
    {
        return $this->state(['natureza' => Natureza::PagamentoFatura]);
    }

    /** Pagamento ligado à fatura de um cartão (cartão e mês que ele paga). */
    public function pagaFatura(Cartao $cartao, string $competencia): static
    {
        return $this->state([
            'natureza'           => Natureza::PagamentoFatura,
            'meio'               => Meio::Debito,
            'user_id'            => $cartao->user_id,
            'banco_id'           => $cartao->banco_id,
            'fatura_cartao_id'   => $cartao->id,
            'fatura_competencia' => $competencia,
        ]);
    }

    public function resgate(): static
    {
        return $this->state(['natureza' => Natureza::Resgate]);
    }
}
