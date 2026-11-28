<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('Demo accounts may only be seeded in local or testing environments.');
        }

        $admin = User::factory()->create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'role' => UserRole::Admin,
        ]);

        // The one store, owned by the admin. An account cannot register a store of
        // its own, so this is the only vendor row the marketplace ever has, and it
        // is run from the admin panel (/admin).
        Vendor::factory()->create([
            'store_name' => 'BStore',
            'user_id' => $admin->id,
        ]);

        // The marketplace brand name (replaces the old store_name concept).
        Setting::updateOrCreate(['key' => 'site_name'], ['value' => 'BStore']);

        // Operations Staff are created directly by the admin. They sign into the
        // panel with the staff role and reach Products, Inventory and Orders only.
        User::factory()->create([
            'name' => 'Operations Staff',
            'email' => 'staff@example.com',
            'role' => UserRole::Staff,
        ]);

        // A plain buyer with no store and no panel access.
        User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        $this->call(DemoProductSeeder::class);
        $this->call(PhotographyDemoSeeder::class);

        // Order history last: it sells the products the two seeders above just created,
        // and is what gives the admin dashboard charts something to draw.
        $this->call(DemoOrderSeeder::class);
    }
}
