<?php

namespace Database\Factories;

use App\Models\{Banco, Divida, User};
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Divida>
 */
class DividaFactory extends Factory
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
            'descricao'          => 'Empréstimo ' . fake()->unique()->word(),
            'total'              => 1_200_000,
            'restante'           => 700_000,
            'parcela'            => 50_000,
            'parcelas_restantes' => 14,
            'dia_vencimento'     => 10,
        ];
    }

    /** Dívida já paga: não aparece no "quanto devo". */
    public function quitada(): static
    {
        return $this->state(['restante' => 0, 'parcelas_restantes' => 0]);
    }

    /** Dívida de um banco, do mesmo usuário informado. */
    public function doBanco(Banco $banco): static
    {
        return $this->state(['banco_id' => $banco->id]);
    }
}
