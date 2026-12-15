<?php

namespace Database\Factories;

use App\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;

class BookFactory extends Factory
{
    public function definition(): array
    {
        $quantity = fake()->numberBetween(1, 12);

        return [
            'title' => ucfirst(fake()->words(4, true)),
            'author' => fake()->name(),
            'isbn' => fake()->unique()->isbn13(),
            'description' => fake()->paragraph(),
            'category_id' => Category::factory(),
            'publisher' => fake()->company(),
            'publication_year' => fake()->numberBetween(1950, today()->year),
            'quantity' => $quantity,
            'available_quantity' => $quantity,
            'status' => 'active',
        ];
    }
}
