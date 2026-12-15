<?php

namespace Database\Factories;

use App\Enums\TipoConta;
use App\Models\{Banco, Conta, User};
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Conta>
 */
class ContaFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id'  => User::factory(),
            'banco_id' => Banco::factory(),
            'tipo'     => fake()->randomElement(TipoConta::cases()),
            'saldo'    => fake()->numberBetween(0, 5_000_000),
        ];
    }

    public function corrente(): static
    {
        return $this->state(['tipo' => TipoConta::Corrente]);
    }

    public function poupanca(): static
    {
        return $this->state(['tipo' => TipoConta::Poupanca]);
    }
}
