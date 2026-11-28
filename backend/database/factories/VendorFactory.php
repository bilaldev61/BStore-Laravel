<?php

namespace Database\Factories;

use App\Enums\VendorStaffRole;
use App\Enums\VendorStatus;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Vendor>
 */
class VendorFactory extends Factory
{
    /**
     * The Seller Center authorises through the pivot, so every store the tests
     * create needs its owner row as well.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (Vendor $vendor): void {
            if ($vendor->user_id === null || $vendor->staff()->where('user_id', $vendor->user_id)->exists()) {
                return;
            }

            $vendor->staff()->create(['user_id' => $vendor->user_id, 'role' => VendorStaffRole::Owner]);
        });
    }

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'store_name' => fake()->company(),
            'slug' => fake()->unique()->slug(),
            'commission_rate' => 10,
            'status' => VendorStatus::Approved,
        ];
    }
}
