<?php

namespace Database\Factories;

use App\Models\{Cartao, Fatura};
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Fatura>
 */
class FaturaFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'cartao_id'      => Cartao::factory(),
            'pluggy_bill_id' => (string) Str::uuid(),
            'competencia'    => '2026-12',
            'fechamento'     => '2026-12-03',
            'vencimento'     => '2026-12-12',
            'total'          => fake()->numberBetween(10_000, 500_000),
            'minimo'         => 0,
            'encargos'       => 0,
            'pago'           => 0,
        ];
    }
}
