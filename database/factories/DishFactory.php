<?php

namespace Database\Factories;

use App\Enums\DishStatus;
use App\Models\Category;
use App\Models\Dish;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Dish> */
class DishFactory extends Factory
{
    public function definition(): array
    {
        return [
            'category_id' => Category::factory(),
            'name' => ucfirst($this->faker->unique()->words(3, true)),
            'description' => $this->faker->sentence(12),
            'price' => $this->faker->randomFloat(2, 3, 30),
            'prep_minutes' => $this->faker->numberBetween(2, 25),
            'status' => DishStatus::Available,
            'tags' => [],
            'allergens' => [],
            'position' => $this->faker->numberBetween(1, 50),
        ];
    }

    public function soldOut(): static
    {
        return $this->state(['status' => DishStatus::SoldOut]);
    }

    public function hidden(): static
    {
        return $this->state(['status' => DishStatus::Hidden]);
    }
}
