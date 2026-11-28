<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\VendorStatus;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The marketplace runs one store, so there is no seller onboarding.
 *
 * The vendor row is created by DatabaseSeeder and owned by an administrator. The
 * route that let an account register a store of its own is gone, and so is the
 * site setting that used to gate it: the router refuses the request outright,
 * which means re-adding the endpoint later takes more than flipping a switch.
 * What stays under test is the workspace that operates the one store, and the
 * gate that keeps an unapproved store from using it.
 */
class VendorOnboardingTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_account_cannot_register_a_store_of_its_own(): void
    {
        $user = User::factory()->create(['role' => UserRole::Customer]);

        // GET and PUT /vendors/me still serve the platform owner, so a POST reaches
        // the URI and is refused by the router rather than by a setting it can be
        // talked around.
        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/vendors/me', ['store_name' => 'Home Appliance Hub'])
            ->assertStatus(405);

        $this->assertDatabaseCount('vendors', 0);
        $this->assertSame(UserRole::Customer, $user->fresh()->role);
    }

    public function test_the_administrator_works_the_platform_store_from_both_panels(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        Vendor::factory()->create([
            'user_id' => $admin->id,
            'store_name' => 'Platform Store',
            'status' => VendorStatus::Approved,
        ]);

        // Losing the admin role here would lock the owner out of the panel, so the
        // same account has to reach the admin routes and the store workspace alike.
        $this->assertSame(UserRole::Admin, $admin->fresh()->role);
        $this->actingAs($admin, 'sanctum');
        $this->getJson('/api/v1/admin/vendors')->assertOk();
        $this->getJson('/api/v1/vendors/me/analytics')->assertOk();
        $this->getJson('/api/v1/vendors/me/orders')->assertOk();
        $this->postJson('/api/v1/vendors/me/products', [
            'name' => 'Platform Store Goods',
            'category_id' => Category::factory()->create()->id,
            'variants' => [['price' => 100000, 'quantity' => 5]],
        ])->assertCreated()->assertJsonPath('data.name', 'Platform Store Goods');

        $otherProduct = Product::factory()->create(['vendor_id' => Vendor::factory()->create()->id]);
        $this->getJson('/api/v1/vendors/me/products')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/vendors/me/products/' . $otherProduct->id)->assertNotFound();
    }

    public function test_a_pending_store_can_read_its_profile_but_cannot_sell_yet(): void
    {
        $user = User::factory()->create();
        Vendor::factory()->create(['user_id' => $user->id, 'status' => VendorStatus::Pending]);

        // The profile drives the status screen, so a pending store can read it.
        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/vendors/me')
            ->assertOk()
            ->assertJsonPath('data.status', VendorStatus::Pending->value);

        // Approval is what unlocks the workspace itself, not just storefront
        // visibility, so every operating route stays closed until then.
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/vendors/me/products')->assertForbidden();
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/vendors/me/orders')->assertForbidden();
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/vendors/me/analytics')->assertForbidden();
        $this->putJson('/api/v1/vendors/me', ['store_name' => 'Renamed While Pending'])->assertForbidden();
        $this->postJson('/api/v1/vendors/me/products', [
            'name' => 'Listed Too Early',
            'category_id' => Category::factory()->create()->id,
            'variants' => [['price' => 50000, 'quantity' => 3]],
        ])->assertForbidden();
        $this->assertDatabaseCount('products', 0);

        // Approving it opens the same requests without any other change.
        $user->store()->update(['status' => VendorStatus::Approved]);
        $this->getJson('/api/v1/vendors/me/products')->assertOk();
    }

    public function test_the_account_payload_carries_the_store_for_the_header(): void
    {
        $user = User::factory()->create(['role' => UserRole::Vendor]);
        Vendor::factory()->create(['user_id' => $user->id, 'status' => VendorStatus::Approved]);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.role', UserRole::Vendor->value)
            ->assertJsonPath('data.store.status', VendorStatus::Approved->value);

        $customer = User::factory()->create(['role' => UserRole::Customer]);

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.store', null);
    }
}
