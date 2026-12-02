<?php

namespace Database\Factories;

use App\Enums\SelectionType;
use App\Models\OptionGroup;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<OptionGroup> */
class OptionGroupFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => ucfirst($this->faker->unique()->words(2, true)),
            'title' => 'Choose '.$this->faker->word(),
            'selection' => SelectionType::Single,
            'is_required' => false,
            'max_choices' => 1,
            'is_free' => false,
        ];
    }

    public function multiple(?int $max = null): static
    {
        return $this->state(['selection' => SelectionType::Multiple, 'max_choices' => $max]);
    }

    public function required(): static
    {
        return $this->state(['is_required' => true]);
    }
}
