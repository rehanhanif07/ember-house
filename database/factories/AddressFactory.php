<?php

namespace Database\Factories;

use App\Models\Address;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Address> */
class AddressFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'label' => 'Home',
            'line1' => $this->faker->streetAddress(),
            'line2' => null,
            'city' => 'Springfield',
            'postcode' => '62701',
            'instructions' => null,
            'is_default' => false,
        ];
    }
}
