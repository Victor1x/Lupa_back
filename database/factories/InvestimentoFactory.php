<?php

namespace Database\Factories;

use App\Enums\{SituacaoInvestimento, TipoInvestimento};
use App\Models\{Banco, Investimento, User};
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Investimento> */
class InvestimentoFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $aplicado = fake()->numberBetween(10_000, 5_000_000);
        $rendido  = fake()->numberBetween(0, 500_000);

        return [
            'user_id'              => User::factory(),
            'banco_id'             => Banco::factory(),
            'pluggy_investment_id' => fake()->uuid(),
            'nome'                 => 'CDB ' . fake()->company(),
            'tipo'                 => TipoInvestimento::RendaFixa,
            'subtipo'              => 'CDB',
            'saldo'                => $aplicado + $rendido,
            'valor_aplicado'       => $aplicado,
            'rendimento'           => $rendido,
            'situacao'             => SituacaoInvestimento::Ativo,
        ];
    }

    public function resgatado(): static
    {
        return $this->state(['situacao' => SituacaoInvestimento::Resgatado, 'saldo' => 0]);
    }
}
