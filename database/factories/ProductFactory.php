<?php

namespace Database\Factories;

use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Usado só em testes automatizados.
 *
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->word(),
            'location' => 'despensa',
            'unit' => 'un',
            'quantity' => 2,
            'min_quantity' => 1,
        ];
    }
}
