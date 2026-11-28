<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorInventory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Two-tier access for the server-rendered admin panel.
 *
 * Operations Staff reach Products, Inventory and Orders. Everything above them is
 * reserved for the Super Admin. Both tiers drive the single operations store through
 * VendorCatalogService, so the panel can create products and adjust stock.
 */
class AdminStaffAccessTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
    }

    private function staff(): User
    {
        return User::factory()->create(['role' => UserRole::Staff, 'is_active' => true]);
    }

    private function operationsStore(): Vendor
    {
        return Vendor::factory()->create(['user_id' => $this->admin()->id]);
    }

    public function test_guests_are_sent_to_the_panel_login(): void
    {
        $this->get(route('admin.products'))->assertRedirect(route('admin.login'));
    }

    public function test_staff_can_open_products_and_inventory(): void
    {
        $this->operationsStore();

        $this->actingAs($this->staff(), 'web')
            ->get(route('admin.products'))
            ->assertOk();

        $this->actingAs($this->staff(), 'web')
            ->get(route('admin.inventory'))
            ->assertOk();
    }

    public function test_staff_is_redirected_from_super_admin_areas(): void
    {
        $staff = $this->staff();

        foreach (['admin.dashboard', 'admin.customers', 'admin.accounts'] as $route) {
            $this->actingAs($staff, 'web')
                ->get(route($route))
                ->assertRedirect(route('admin.products'))
                ->assertSessionHas('error');
        }
    }

    public function test_admin_reaches_every_section(): void
    {
        $admin = $this->admin();
        Vendor::factory()->create(['user_id' => $admin->id]);

        foreach (['admin.dashboard', 'admin.customers', 'admin.accounts'] as $route) {
            $this->actingAs($admin, 'web')->get(route($route))->assertOk();
        }
    }

    public function test_staff_can_create_a_product_in_the_operations_store(): void
    {
        $store = $this->operationsStore();
        $category = Category::factory()->create();

        $this->actingAs($this->staff(), 'web')
            ->post(route('admin.products.store'), [
                'category_id' => $category->id,
                'name' => 'Panel Widget',
                'status' => 'approved',
                'price' => 50000,
                'quantity' => 10,
                'is_available' => true,
            ])
            ->assertRedirect(route('admin.products'));

        $this->assertDatabaseHas('products', [
            'name' => 'Panel Widget',
            'vendor_id' => $store->id,
        ]);
    }

    public function test_staff_can_adjust_stock_on_a_store_variant(): void
    {
        $store = $this->operationsStore();
        $inventory = VendorInventory::factory()->create([
            'vendor_id' => $store->id,
            'quantity' => 20,
            'reserved_quantity' => 0,
            'lock_version' => 1,
        ]);

        $this->actingAs($this->staff(), 'web')
            ->patch(route('admin.inventory.update', $inventory), [
                'lock_version' => 1,
                'price' => 120000,
                'quantity' => 42,
                'is_available' => true,
            ])
            ->assertSessionHas('status');

        $this->assertDatabaseHas('vendor_inventories', [
            'id' => $inventory->id,
            'quantity' => 42,
            'price' => 120000,
        ]);
    }

    public function test_a_staff_account_cannot_touch_another_store_inventory(): void
    {
        $store = $this->operationsStore();
        $otherVendor = Vendor::factory()->create();
        $foreign = VendorInventory::factory()->create(['vendor_id' => $otherVendor->id, 'lock_version' => 1]);

        $this->actingAs($this->staff(), 'web')
            ->patch(route('admin.inventory.update', $foreign), [
                'lock_version' => 1,
                'quantity' => 5,
            ])
            ->assertForbidden();

        $this->assertNotNull($store->id);
    }

    public function test_admin_can_create_a_staff_member(): void
    {
        $this->actingAs($this->admin(), 'web')
            ->post(route('admin.accounts.store'), [
                'name' => 'New Staff',
                'email' => 'new.staff@example.com',
                'password' => 'password123',
                'password_confirmation' => 'password123',
                'role' => UserRole::Staff->value,
            ])
            ->assertSessionHas('status');

        $this->assertDatabaseHas('users', [
            'email' => 'new.staff@example.com',
            'role' => 'staff',
            'is_active' => true,
        ]);
    }

    public function test_the_last_active_admin_cannot_be_disabled(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin, 'web')
            ->patch(route('admin.accounts.toggle', $admin))
            ->assertSessionHas('error');

        $this->assertTrue($admin->fresh()->is_active);
    }

    public function test_staff_can_upload_images_when_creating_a_product(): void
    {
        // The committed disk is public/ itself, so it is faked: a test must not leave
        // artwork inside the repository.
        Storage::fake('committed');
        $this->operationsStore();
        $category = Category::factory()->create();

        $this->actingAs($this->staff(), 'web')
            ->post(route('admin.products.store'), [
                'category_id' => $category->id,
                'name' => 'Camera Kit',
                'status' => 'approved',
                'price' => 50000,
                'quantity' => 3,
                'images' => [UploadedFile::fake()->image('front.jpg'), UploadedFile::fake()->image('back.png')],
            ])
            ->assertRedirect(route('admin.products'));

        $product = Product::firstWhere('name', 'Camera Kit');
        $this->assertSame(2, $product->images()->count());
        $this->assertSame(1, $product->images()->where('is_primary', true)->count());

        // Named after the listing and re-encoded as WebP under public/products, which is a
        // tracked directory: the hashed /storage/products/... shape lived on a gitignored
        // disk and never reached anyone who cloned the project.
        $this->assertSame(
            ["/products/{$product->slug}.webp", "/products/{$product->slug}-2.webp"],
            $product->images()->orderBy('id')->pluck('path')->all(),
        );
        Storage::disk('committed')->assertExists("products/{$product->slug}.webp");
        Storage::disk('committed')->assertExists("products/{$product->slug}-2.webp");
    }

    public function test_media_editor_removes_replaces_and_sets_the_primary_image(): void
    {
        Storage::fake('committed');
        $store = $this->operationsStore();
        $product = Product::factory()->create(['vendor_id' => $store->id]);

        // Seed two images through the media route.
        $this->actingAs($this->staff(), 'web')
            ->post(route('admin.products.media', $product), [
                'images' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
            ])
            ->assertSessionHas('status');

        $images = $product->images()->orderBy('id')->get();
        $this->assertCount(2, $images);
        $this->assertTrue($images[0]->is_primary);

        // Add a third, remove the original primary, and promote the other existing image.
        $drop = $images[0];
        $keep = $images[1];
        $this->actingAs($this->staff(), 'web')
            ->post(route('admin.products.media', $product), [
                'images' => [UploadedFile::fake()->image('c.jpg')],
                'remove_images' => [$drop->id],
                'primary_image_id' => $keep->id,
            ])
            ->assertSessionHas('status');

        $remaining = $product->images()->orderBy('id')->get();
        $this->assertCount(2, $remaining);
        $this->assertFalse($remaining->contains('id', $drop->id));
        $this->assertSame($keep->id, $remaining->firstWhere('is_primary', true)->id);
    }
}
