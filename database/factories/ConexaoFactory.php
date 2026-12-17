<?php

namespace Database\Factories;

use App\Enums\StatusConexao;
use App\Models\{Conexao, User};
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Conexao>
 */
class ConexaoFactory extends Factory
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
            'pluggy_item_id' => fake()->uuid(),
            'conector_id'    => fake()->numberBetween(201, 999),
            'conector_nome'  => 'Pluggy Bank',
            'banco_id'       => null,
            'status'         => StatusConexao::Atualizada,
        ];
    }

    public function comStatus(StatusConexao $status): static
    {
        return $this->state(['status' => $status]);
    }
}
