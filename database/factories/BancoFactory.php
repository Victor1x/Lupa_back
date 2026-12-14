<?php

namespace Database\Factories;

use App\Models\Banco;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Banco>
 */
class BancoFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $nome = fake()->unique()->company();

        return [
            'slug' => Str::limit(Str::slug($nome), 40, ''),
            'nome' => Str::limit($nome, 80, ''),
            'cor'  => fake()->hexColor(),
        ];
    }
}
