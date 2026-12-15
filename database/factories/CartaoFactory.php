<?php

namespace Database\Factories;

use App\Models\{Banco, Cartao, User};
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Cartao>
 */
class CartaoFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id'        => User::factory(),
            'banco_id'       => Banco::factory(),
            'nome'           => 'Cartão ' . fake()->unique()->word(),
            'limite'         => fake()->numberBetween(100_000, 2_000_000),
            'dia_fechamento' => fake()->numberBetween(1, 28),
            'dia_vencimento' => fake()->numberBetween(1, 28),
        ];
    }

    public function fechaNoDia(int $dia): static
    {
        return $this->state(['dia_fechamento' => $dia]);
    }
}
