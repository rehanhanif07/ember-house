<?php

namespace Database\Factories;

use App\Models\OptionChoice;
use App\Models\OptionGroup;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<OptionChoice> */
class OptionChoiceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'option_group_id' => OptionGroup::factory(),
            'name' => ucfirst($this->faker->unique()->words(2, true)),
            'price' => 0,
            'is_default' => false,
            'is_available' => true,
            'position' => $this->faker->numberBetween(1, 20),
        ];
    }
}
