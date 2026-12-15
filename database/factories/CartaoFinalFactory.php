<?php

namespace Database\Factories;

use App\Models\{Cartao, CartaoFinal};
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CartaoFinal>
 */
class CartaoFinalFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'cartao_id' => Cartao::factory(),
            'final'     => fake()->unique()->numerify('####'),
            'virtual'   => false,
            'apelido'   => null,
        ];
    }

    public function virtual(?string $apelido = null): static
    {
        return $this->state(['virtual' => true, 'apelido' => $apelido]);
    }
}
