<?php

namespace Database\Factories;

use App\Models\Categoria;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Categoria>
 */
class CategoriaFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $nome = Str::ucfirst(fake()->unique()->word());

        return [
            'slug'  => Str::limit(Str::slug($nome), 40, ''),
            'nome'  => Str::limit($nome, 60, ''),
            'cor'   => fake()->hexColor(),
            'icone' => '🏷️',
        ];
    }
}
