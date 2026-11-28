<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Enums\VendorStaffRole;
use App\Enums\VendorStatus;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SubOrder;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorInventory;
use App\Models\VendorStaff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A store run by more than the account that opened it.
 *
 * The Seller Center unlocks through the `vendor_staff` pivot, so these tests
 * hold each role to the capabilities its role grants: a warehouse hand who
 * restocks without repricing, a manager who fulfils but never touches the team,
 * and an owner who is the only one handing out access.
 */
class VendorStaffDelegationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A store with its owner, plus a registered account working on it.
     *
     * @return array{0: Vendor, 1: User, 2: User, 3: VendorStaff}
     */
    private function storeWith(VendorStaffRole $role): array
    {
        $owner = User::factory()->create(['role' => UserRole::Vendor, 'email' => 'owner@example.test']);
        $vendor = Vendor::factory()->create(['user_id' => $owner->id]);
        $staff = User::factory()->create(['email' => 'worker@example.test']);
        $member = VendorStaff::factory()->create([
            'vendor_id' => $vendor->id,
            'user_id' => $staff->id,
            'role' => $role,
            'invited_by_user_id' => $owner->id,
        ]);

        return [$vendor, $owner, $staff, $member];
    }

    /**
     * @return array{0: VendorInventory, 1: ProductVariant}
     */
    private function stockRow(Vendor $vendor): array
    {
        $product = Product::factory()->create(['vendor_id' => $vendor->id]);
        $variant = ProductVariant::factory()->create(['product_id' => $product->id]);
        $inventory = VendorInventory::factory()->create([
            'vendor_id' => $vendor->id,
            'variant_id' => $variant->id,
            'price' => 100000,
            'quantity' => 10,
            'reserved_quantity' => 0,
        ]);

        return [$inventory, $variant];
    }

    /**
     * @return array<string, mixed>
     */
    private function productPayload(): array
    {
        return [
            'category_id' => Category::factory()->create()->id,
            'name' => 'Warehouse Goods',
            'variants' => [['price' => 250000, 'quantity' => 7]],
        ];
    }

    public function test_a_stock_keeper_can_restock_but_never_reprice(): void
    {
        [$vendor,, $staff] = $this->storeWith(VendorStaffRole::StockKeeper);
        [$inventory] = $this->stockRow($vendor);

        $this->actingAs($staff, 'sanctum')
            ->putJson('/api/v1/vendors/me/inventory/' . $inventory->id, ['quantity' => 24, 'lead_time_days' => 3])
            ->assertOk()
            ->assertJsonPath('data.quantity', 24);

        $this->putJson('/api/v1/vendors/me/inventory/' . $inventory->id, ['price' => 90000])
            ->assertForbidden()
            ->assertJsonPath('message', 'Changing the price of a listing needs the products.manage capability.');
        $this->assertSame(100000, (int) $inventory->fresh()->price);
    }

    public function test_a_stock_keeper_is_locked_out_of_everything_else(): void
    {
        [$vendor,, $staff] = $this->storeWith(VendorStaffRole::StockKeeper);
        $this->actingAs($staff, 'sanctum');

        $this->postJson('/api/v1/vendors/me/products', $this->productPayload())->assertForbidden();
        $this->putJson('/api/v1/vendors/me', ['store_name' => 'Renamed'])->assertForbidden();
        $this->getJson('/api/v1/vendors/me/analytics')->assertForbidden();
        $this->getJson('/api/v1/vendors/me/orders-export')->assertForbidden();
        $this->getJson('/api/v1/vendors/me/staff')->assertForbidden();

        // Reading the store profile is allowed, so the panel can explain the role.
        $this->getJson('/api/v1/vendors/me')->assertOk()->assertJsonPath('data.id', $vendor->id);
        $this->assertNotSame('Renamed', $vendor->fresh()->store_name);
    }

    public function test_a_stock_keeper_reads_products_orders_and_own_store(): void
    {
        [$vendor,, $staff] = $this->storeWith(VendorStaffRole::StockKeeper);
        $this->stockRow($vendor);
        SubOrder::factory()->create(['vendor_id' => $vendor->id]);

        $this->actingAs($staff, 'sanctum')
            ->getJson('/api/v1/vendors/me/products')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/vendors/me/inventory')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/vendors/me/orders')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_a_stock_keeper_cannot_move_an_order(): void
    {
        [$vendor,, $staff] = $this->storeWith(VendorStaffRole::StockKeeper);
        $subOrder = $this->paidSubOrder($vendor);

        $this->actingAs($staff, 'sanctum')
            ->patchJson('/api/v1/vendors/me/orders/' . $subOrder->id . '/status', ['status' => 'confirmed'])
            ->assertForbidden();
        $this->assertSame(OrderStatus::Pending, $subOrder->fresh()->status);
    }

    public function test_a_manager_runs_the_store_but_never_the_team(): void
    {
        [$vendor,, $staff] = $this->storeWith(VendorStaffRole::Manager);
        [$inventory] = $this->stockRow($vendor);
        $subOrder = $this->paidSubOrder($vendor);

        $this->actingAs($staff, 'sanctum')->postJson('/api/v1/vendors/me/products', $this->productPayload())->assertCreated();
        $this->putJson('/api/v1/vendors/me/inventory/' . $inventory->id, ['price' => 90000, 'sale_price' => 80000])
            ->assertOk()
            ->assertJsonPath('data.sale_price', 80000);
        $this->patchJson('/api/v1/vendors/me/orders/' . $subOrder->id . '/status', ['status' => 'confirmed'])->assertOk();
        $this->getJson('/api/v1/vendors/me/analytics')->assertOk();

        // The audit trail names the person who did the work, not the owner.
        $this->assertDatabaseHas('order_status_histories', [
            'sub_order_id' => $subOrder->id,
            'changed_by_user_id' => $staff->id,
        ]);

        $this->putJson('/api/v1/vendors/me', ['store_name' => 'Renamed'])->assertForbidden();
        $this->getJson('/api/v1/vendors/me/staff')->assertForbidden();
        $this->assertNotSame('Renamed', $vendor->fresh()->store_name);
    }

    public function test_the_owner_hands_out_and_takes_back_access(): void
    {
        [$vendor, $owner] = $this->storeWith(VendorStaffRole::Manager);
        $this->actingAs($owner, 'sanctum');

        $newcomer = User::factory()->create(['email' => 'warehouse@example.test']);

        $created = $this->postJson('/api/v1/vendors/me/staff', [
            'email' => 'Warehouse@Example.test',
            'role' => 'stock_keeper',
        ])->assertCreated()->assertJsonPath('data.role', 'stock_keeper')
            ->assertJsonPath('data.role_label', 'Stock keeper')
            ->assertJsonPath('data.user.email', 'warehouse@example.test')
            ->assertJsonPath('data.invited_by.id', $owner->id)
            ->json('data');

        // The email is matched whatever its case, and only once per person.
        $this->postJson('/api/v1/vendors/me/staff', ['email' => 'warehouse@example.test', 'role' => 'manager'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->putJson('/api/v1/vendors/me/staff/' . $created['id'], ['role' => 'manager'])
            ->assertOk()->assertJsonPath('data.role', 'manager');
        $this->deleteJson('/api/v1/vendors/me/staff/' . $created['id'])->assertNoContent();
        $this->assertDatabaseMissing('vendor_staff', ['id' => $created['id']]);

        // The owner always leads the list and cannot be dropped from it.
        $this->getJson('/api/v1/vendors/me/staff')->assertOk()
            ->assertJsonPath('data.0.is_owner', true)
            ->assertJsonPath('data.0.user.email', 'owner@example.test');

        $ownerRow = VendorStaff::query()->where('vendor_id', $vendor->id)->where('role', 'owner')->sole();
        $this->putJson('/api/v1/vendors/me/staff/' . $ownerRow->id, ['role' => 'manager'])->assertUnprocessable();
        $this->deleteJson('/api/v1/vendors/me/staff/' . $ownerRow->id)->assertUnprocessable();
        $this->assertDatabaseHas('vendor_staff', ['id' => $ownerRow->id, 'role' => 'owner']);
    }

    public function test_staff_are_only_chosen_from_accounts_that_can_work_for_someone(): void
    {
        [$vendor, $owner] = $this->storeWith(VendorStaffRole::Manager);
        $this->actingAs($owner, 'sanctum');

        $this->postJson('/api/v1/vendors/me/staff', ['email' => 'nobody@example.test', 'role' => 'manager'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');

        // An account running its own store would lose it in the panel.
        $rival = User::factory()->create(['role' => UserRole::Vendor, 'email' => 'rival@example.test']);
        Vendor::factory()->create(['user_id' => $rival->id]);
        $this->postJson('/api/v1/vendors/me/staff', ['email' => 'rival@example.test', 'role' => 'manager'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');

        // Ownership never travels through this endpoint.
        $this->postJson('/api/v1/vendors/me/staff', ['email' => 'warehouse@example.test', 'role' => 'owner'])
            ->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->assertDatabaseMissing('vendor_staff', ['vendor_id' => $vendor->id, 'user_id' => $rival->id]);
    }

    public function test_a_staff_member_never_reaches_another_store(): void
    {
        [,, $staff] = $this->storeWith(VendorStaffRole::Manager);
        $this->actingAs($staff, 'sanctum');

        $foreignVendor = Vendor::factory()->create();
        $foreignProduct = Product::factory()->create(['vendor_id' => $foreignVendor->id]);
        [$foreignStock] = $this->stockRow($foreignVendor);
        $foreignSub = $this->paidSubOrder($foreignVendor);

        $this->getJson('/api/v1/vendors/me/products/' . $foreignProduct->id)->assertNotFound();
        $this->putJson('/api/v1/vendors/me/inventory/' . $foreignStock->id, ['quantity' => 99])->assertNotFound();
        $this->patchJson('/api/v1/vendors/me/orders/' . $foreignSub->id . '/status', ['status' => 'confirmed'])->assertNotFound();

        // Nothing on the other store moved either.
        $this->assertSame($foreignVendor->id, Product::find($foreignProduct->id)?->vendor_id);
        $this->assertSame(10, (int) $foreignStock->fresh()->quantity);
        $this->assertSame(OrderStatus::Pending, $foreignSub->fresh()->status);
    }

    public function test_an_owner_cannot_manage_the_team_of_another_store(): void
    {
        [, $owner] = $this->storeWith(VendorStaffRole::StockKeeper);
        $foreignVendor = Vendor::factory()->create();
        $foreignOwnerRow = VendorStaff::query()->where('vendor_id', $foreignVendor->id)->sole();

        $this->actingAs($owner, 'sanctum')
            ->putJson('/api/v1/vendors/me/staff/' . $foreignOwnerRow->id, ['role' => 'stock_keeper'])
            ->assertNotFound();
        $this->deleteJson('/api/v1/vendors/me/staff/' . $foreignOwnerRow->id)->assertNotFound();

        $this->assertDatabaseHas('vendor_staff', ['id' => $foreignOwnerRow->id, 'role' => 'owner']);
    }

    public function test_a_suspended_store_locks_out_its_staff(): void
    {
        [$vendor,, $staff] = $this->storeWith(VendorStaffRole::StockKeeper);
        $vendor->update(['status' => VendorStatus::Suspended]);

        $this->actingAs($staff, 'sanctum')
            ->getJson('/api/v1/vendors/me/inventory')
            ->assertForbidden()
            ->assertJsonPath('message', 'Your store is not active.');
    }

    public function test_the_profile_reports_the_role_and_its_capabilities(): void
    {
        [$vendor, $owner, $staff] = $this->storeWith(VendorStaffRole::StockKeeper);

        $this->actingAs($staff, 'sanctum')->getJson('/api/v1/vendors/me')
            ->assertOk()
            ->assertJsonPath('data.id', $vendor->id)
            ->assertJsonPath('role', 'stock_keeper')
            ->assertJsonPath('is_owner', false)
            ->assertJsonPath('permissions.0', 'products.view');

        $this->actingAs($owner, 'sanctum')->getJson('/api/v1/vendors/me')
            ->assertOk()
            ->assertJsonPath('role', 'owner')
            ->assertJsonPath('is_owner', true)
            ->assertJsonCount(9, 'permissions');
    }

    public function test_the_account_payload_carries_the_membership_store(): void
    {
        [$vendor,, $staff] = $this->storeWith(VendorStaffRole::StockKeeper);

        $this->actingAs($staff, 'sanctum')->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.store.id', $vendor->id)
            ->assertJsonPath('data.store.store_name', $vendor->store_name);

        $this->putJson('/api/v1/auth/profile', ['name' => 'Warehouse Manager Nora'])
            ->assertOk()
            ->assertJsonPath('data.store.id', $vendor->id);
    }

    /**
     * A sub order the vendor is allowed to confirm.
     */
    private function paidSubOrder(Vendor $vendor): SubOrder
    {
        return SubOrder::factory()->create([
            'vendor_id' => $vendor->id,
            'order_id' => Order::factory()->create(['payment_status' => 'paid'])->id,
            'status' => OrderStatus::Pending,
        ]);
    }
}
