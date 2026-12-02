<?php

namespace Database\Factories;

use App\Enums\PromoType;
use App\Models\PromoCode;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PromoCode> */
class PromoCodeFactory extends Factory
{
    public function definition(): array
    {
        return [
            'code' => strtoupper($this->faker->unique()->bothify('SAVE##??')),
            'description' => null,
            'type' => PromoType::Percent,
            'value' => 10,
            'is_active' => true,
        ];
    }

    public function fixed(float $amount): static
    {
        return $this->state(['type' => PromoType::Fixed, 'value' => $amount]);
    }
}
