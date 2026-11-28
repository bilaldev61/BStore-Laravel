<?php

namespace Database\Factories;

use App\Enums\VendorStaffRole;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorStaff;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VendorStaff>
 */
class VendorStaffFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'vendor_id' => Vendor::factory(),
            'user_id' => User::factory(),
            'role' => VendorStaffRole::StockKeeper,
            'invited_by_user_id' => null,
        ];
    }

    /**
     * Runs the catalogue, stock, orders and reporting of the store.
     */
    public function manager(): static
    {
        return $this->state(fn (): array => ['role' => VendorStaffRole::Manager]);
    }

    /**
     * Keeps quantities correct and reads the rest.
     */
    public function stockKeeper(): static
    {
        return $this->state(fn (): array => ['role' => VendorStaffRole::StockKeeper]);
    }
}
