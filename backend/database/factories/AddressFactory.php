<?php

namespace Database\Factories;

use App\Models\Address;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Address>
 */
class AddressFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'title' => 'Home',
            'province' => 'California',
            'city' => 'Los Angeles',
            'postal_code' => fake()->numerify('##########'),
            'address_line' => fake()->streetAddress(),
            'recipient_name' => fake()->name(),
            'recipient_phone' => fake()->numerify('##########'),
            'is_default' => false,
        ];
    }
}
