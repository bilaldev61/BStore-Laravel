<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Refund;
use App\Models\User;
use App\Models\VendorInventory;
use App\Services\AdminDashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Buyer-initiated cancellation: a shopper raises a request from the storefront, then a
 * staff member approves (cancel + restock, queue a refund if paid) or rejects it.
 */
class OrderCancellationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Place a real order through the checkout so sub-orders, items and stock are
     * consistent. Returns the buyer, the order and the inventory row it drew down.
     *
     * @return array{0: User, 1: Order, 2: VendorInventory}
     */
    private function placeOrder(User $user, int $stock = 10, int $quantity = 2): array
    {
        $product = Product::factory()->create(['is_active' => true]);
        $variant = ProductVariant::factory()->create(['product_id' => $product->id]);
        $inventory = VendorInventory::factory()->create([
            'variant_id' => $variant->id,
            'price' => 200000,
            'quantity' => $stock,
            'reserved_quantity' => 0,
        ]);

        $cart = Cart::factory()->create(['user_id' => $user->id]);
        CartItem::factory()->create([
            'cart_id' => $cart->id,
            'vendor_inventory_id' => $inventory->id,
            'quantity' => $quantity,
            'unit_price_snapshot' => 200000,
        ]);

        $orderId = $this->actingAs($user, 'sanctum')->postJson('/api/v1/orders', [
            'address' => [
                'province' => 'Riverton',
                'city' => 'Riverton',
                'address_line' => '1 Cedar Avenue',
                'recipient_name' => 'Grace Abbott',
                'recipient_phone' => '5550000111',
            ],
        ])->assertCreated()->json('data.id');

        return [$user, Order::findOrFail($orderId), $inventory->fresh()];
    }

    private function staff(): User
    {
        return User::factory()->create(['role' => UserRole::Staff, 'is_active' => true]);
    }

    public function test_buyer_can_request_cancellation_on_a_cancellable_order(): void
    {
        $user = User::factory()->create();
        [$user, $order] = $this->placeOrder($user);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/v1/orders/{$order->id}/cancel", ['reason' => 'Ordered by mistake'])
            ->assertOk()
            ->assertJsonPath('data.cancellation_requested_at', fn($value) => is_string($value))
            ->assertJsonPath('data.can_cancel', false);

        $this->assertNotNull($order->refresh()->cancellation_requested_at);
    }

    public function test_can_cancel_is_false_once_a_request_is_open(): void
    {
        $user = User::factory()->create();
        [$user, $order] = $this->placeOrder($user);

        $this->actingAs($user, 'sanctum')
            ->getJson("/api/v1/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.can_cancel', true);

        $this->actingAs($user, 'sanctum')->postJson("/api/v1/orders/{$order->id}/cancel")->assertOk();

        $this->actingAs($user, 'sanctum')
            ->getJson("/api/v1/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.can_cancel', false);
    }

    public function test_buyer_cannot_cancel_after_shipping(): void
    {
        $user = User::factory()->create();
        [$user, $order] = $this->placeOrder($user);
        $order->update(['status' => OrderStatus::Shipped]);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/v1/orders/{$order->id}/cancel")
            ->assertStatus(422)
            ->assertJsonValidationErrors('order');

        $this->assertNull($order->refresh()->cancellation_requested_at);
    }

    public function test_a_buyer_cannot_cancel_someone_elses_order(): void
    {
        $owner = User::factory()->create();
        [, $order] = $this->placeOrder($owner);
        $intruder = User::factory()->create();

        $this->actingAs($intruder, 'sanctum')
            ->postJson("/api/v1/orders/{$order->id}/cancel")
            ->assertNotFound();
    }

    public function test_approving_an_unpaid_cancellation_restocks_without_a_refund(): void
    {
        $user = User::factory()->create();
        [$user, $order, $inventory] = $this->placeOrder($user, stock: 10, quantity: 2);
        $this->assertSame(8, $inventory->quantity);

        $this->actingAs($user, 'sanctum')->postJson("/api/v1/orders/{$order->id}/cancel")->assertOk();

        $this->actingAs($this->staff(), 'web')
            ->patch(route('admin.orders.cancellation.approve', $order))
            ->assertRedirect();

        $this->assertSame(OrderStatus::Cancelled, $order->refresh()->status);
        $this->assertSame(10, $inventory->refresh()->quantity);
        $this->assertSame(0, Refund::query()->count());
    }

    public function test_approving_a_paid_cancellation_queues_a_pending_refund(): void
    {
        $user = User::factory()->create();
        [$user, $order] = $this->placeOrder($user);

        $payment = Payment::create([
            'order_id' => $order->id,
            'gateway_name' => 'sandbox',
            'reference_id' => 'REF-1',
            'amount' => 400000,
            'status' => PaymentStatus::Paid->value,
            'paid_at' => now(),
        ]);
        $order->update(['payment_status' => PaymentStatus::Paid]);

        $this->actingAs($user, 'sanctum')->postJson("/api/v1/orders/{$order->id}/cancel")->assertOk();

        $this->actingAs($this->staff(), 'web')
            ->patch(route('admin.orders.cancellation.approve', $order))
            ->assertRedirect();

        $this->assertSame(OrderStatus::Cancelled, $order->refresh()->status);

        $refund = Refund::query()->first();
        $this->assertNotNull($refund);
        $this->assertSame($payment->id, $refund->payment_id);
        $this->assertSame('pending', $refund->status);
        $this->assertEquals(400000, (float) $refund->amount);
    }

    public function test_rejecting_a_cancellation_leaves_the_order_untouched(): void
    {
        $user = User::factory()->create();
        [$user, $order] = $this->placeOrder($user);
        $this->actingAs($user, 'sanctum')->postJson("/api/v1/orders/{$order->id}/cancel")->assertOk();

        $this->actingAs($this->staff(), 'web')
            ->patch(route('admin.orders.cancellation.reject', $order))
            ->assertRedirect();

        $order->refresh();
        $this->assertNull($order->cancellation_requested_at);
        $this->assertNotSame(OrderStatus::Cancelled, $order->status);
    }

    public function test_dashboard_reports_inventory_figures(): void
    {
        $user = User::factory()->create();
        $this->placeOrder($user, stock: 10, quantity: 2);

        $cards = app(AdminDashboardService::class)->overview()['cards'];

        $this->assertArrayHasKey('inventory_units', $cards);
        $this->assertArrayHasKey('inventory_value', $cards);
        $this->assertArrayHasKey('out_of_stock', $cards);
        $this->assertSame(8, $cards['inventory_units']);
        $this->assertGreaterThan(0, $cards['inventory_value']);
    }
}
