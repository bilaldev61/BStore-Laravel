<?php

namespace Tests\Feature;

use App\Enums\ContactMessageStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\ContactMessage;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\ProductVariant;
use App\Models\Refund;
use App\Models\SubOrder;
use App\Models\User;
use App\Models\VendorInventory;
use App\Services\AdminDashboardService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The dashboard widgets behind both the JSON API and the Blade panel.
 *
 * Revenue is only ever counted on orders whose payment landed, so almost every case
 * here pairs a paid order with an unpaid one to prove the distinction survives all
 * the way down to the individual bucket.
 */
class AdminDashboardWidgetsTest extends TestCase
{
    use RefreshDatabase;

    private function dashboard(): AdminDashboardService
    {
        return app(AdminDashboardService::class);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin]);
    }

    /**
     * A paid, delivered order carrying one line of `$units` copies of `$price`.
     *
     * @param  array<string, mixed>  $orderAttributes
     */
    private function orderWithLine(
        Category $category,
        string $productName,
        float $price,
        int $units,
        array $orderAttributes = [],
    ): Order {
        $product = Product::factory()->create(['category_id' => $category->id, 'name' => $productName]);
        $variant = ProductVariant::factory()->create(['product_id' => $product->id]);
        $inventory = VendorInventory::factory()->create(['variant_id' => $variant->id, 'price' => $price]);

        $order = Order::factory()->create(array_merge([
            'payment_status' => PaymentStatus::Paid,
            'status' => OrderStatus::Delivered,
            'grand_total' => round($price * $units, 2),
        ], $orderAttributes));

        $subOrder = SubOrder::factory()->create([
            'order_id' => $order->id,
            'vendor_id' => $inventory->vendor_id,
            'status' => $order->status,
        ]);

        OrderItem::factory()->create([
            'sub_order_id' => $subOrder->id,
            'vendor_inventory_id' => $inventory->id,
            'product_name_snapshot' => $productName,
            'unit_price' => $price,
            'quantity' => $units,
            'total_price' => round($price * $units, 2),
        ]);

        return $order;
    }

    public function test_overview_exposes_every_widget_the_panel_renders(): void
    {
        $this->assertSame([
            'cards',
            'revenue_trend',
            'order_status_breakdown',
            'sales_by_category',
            'weekly_rhythm',
            'top_products',
            'top_customers',
            'rating_distribution',
            'top_vendors',
            'recent_orders',
            'pending_queues',
            'attention',
        ], array_keys($this->dashboard()->overview(7)));
    }

    public function test_cards_add_average_order_value_and_units_to_revenue(): void
    {
        $category = Category::factory()->create();
        $this->orderWithLine($category, 'Studio lamp', 100, 3);
        $this->orderWithLine($category, 'Ring light', 200, 1);

        // A pending payment is never revenue, and its units are not sold units either.
        Order::factory()->create(['payment_status' => PaymentStatus::Pending, 'grand_total' => 9000]);

        $cards = $this->dashboard()->cards();

        $this->assertSame(500.0, $cards['revenue_total']);
        $this->assertSame(250.0, $cards['aov_total']);
        $this->assertSame(4, $cards['units_sold_total']);
        $this->assertSame(3, $cards['orders_total']);
    }

    public function test_returning_customers_only_counts_buyers_with_more_than_one_paid_order(): void
    {
        $category = Category::factory()->create();
        $repeat = User::factory()->create(['role' => UserRole::Customer]);
        $once = User::factory()->create(['role' => UserRole::Customer]);

        $this->orderWithLine($category, 'Cable set', 20, 1, ['user_id' => $repeat->id]);
        $this->orderWithLine($category, 'Cable set', 20, 1, ['user_id' => $repeat->id]);
        $this->orderWithLine($category, 'Cable set', 20, 1, ['user_id' => $once->id]);

        // Two orders that never got paid must not make this buyer a repeat customer.
        $unpaid = User::factory()->create(['role' => UserRole::Customer]);
        Order::factory()->create(['user_id' => $unpaid->id, 'payment_status' => PaymentStatus::Pending]);
        Order::factory()->create(['user_id' => $unpaid->id, 'payment_status' => PaymentStatus::Pending]);

        $this->assertSame(1, $this->dashboard()->cards()['returning_customers']);
    }

    public function test_sales_by_category_groups_paid_lines_and_skips_unpaid_orders(): void
    {
        $cams = Category::factory()->create(['name' => 'Cameras']);
        $lights = Category::factory()->create(['name' => 'Lighting']);

        $this->orderWithLine($cams, 'Mirrorless body', 900, 1);
        $this->orderWithLine($lights, 'Softbox kit', 250, 2);
        $this->orderWithLine($lights, 'Softbox kit', 250, 1, ['payment_status' => PaymentStatus::Failed]);

        $rows = $this->dashboard()->salesByCategory();

        $this->assertSame('Cameras', $rows[0]['label']);
        $this->assertSame(900.0, $rows[0]['revenue']);
        $this->assertSame(1, $rows[0]['units']);
        $this->assertSame('Lighting', $rows[1]['label']);
        $this->assertSame(500.0, $rows[1]['revenue']);
        $this->assertSame(2, $rows[1]['units']);
        $this->assertCount(2, $rows, 'The failed payment must not add a category row.');
    }

    public function test_weekly_rhythm_returns_every_weekday_with_revenue_on_the_right_one(): void
    {
        $category = Category::factory()->create();

        // 23 November 2026 is a Monday, and it sits inside the default 90 day window.
        $monday = CarbonImmutable::parse('2026-11-23 10:00:00');
        $order = $this->orderWithLine($category, 'Tripod', 180, 1);
        $order->created_at = $monday;
        $order->save();

        $rhythm = $this->dashboard()->weeklyRhythm();

        $this->assertSame(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'], array_column($rhythm, 'day'));
        $this->assertSame(180.0, $rhythm[0]['revenue']);
        $this->assertSame(1, $rhythm[0]['orders']);
        $this->assertSame(0.0, $rhythm[1]['revenue']);
    }

    public function test_top_products_ranks_by_units_and_carries_the_revenue_behind_them(): void
    {
        $category = Category::factory()->create();
        $this->orderWithLine($category, 'Laptop stand', 40, 3);
        $this->orderWithLine($category, 'Laptop stand', 40, 2);
        $this->orderWithLine($category, 'Monitor arm', 120, 4);

        $rows = $this->dashboard()->topProducts();

        $this->assertSame('Laptop stand', $rows[0]['label']);
        $this->assertSame(5, $rows[0]['units']);
        $this->assertSame(200.0, $rows[0]['revenue']);
        $this->assertSame('Monitor arm', $rows[1]['label']);
        $this->assertSame(480.0, $rows[1]['revenue']);
    }

    public function test_top_customers_ranks_buyers_by_what_they_actually_paid(): void
    {
        $category = Category::factory()->create();
        $bigSpender = User::factory()->create(['role' => UserRole::Customer, 'name' => 'Dana Whitmore']);
        $smallSpender = User::factory()->create(['role' => UserRole::Customer, 'name' => 'Ravi Menon']);

        $this->orderWithLine($category, 'Drone', 800, 1, ['user_id' => $bigSpender->id]);
        $this->orderWithLine($category, 'Batteries', 60, 1, ['user_id' => $smallSpender->id]);
        $this->orderWithLine($category, 'Batteries', 60, 1, ['user_id' => $smallSpender->id]);

        $rows = $this->dashboard()->topCustomers();

        $this->assertSame('Dana Whitmore', $rows[0]['name']);
        $this->assertSame(800.0, $rows[0]['spent']);
        $this->assertSame(1, $rows[0]['orders']);
        $this->assertSame(120.0, $rows[1]['spent']);
        $this->assertSame(2, $rows[1]['orders']);
    }

    public function test_rating_distribution_averages_every_review_on_record(): void
    {
        $category = Category::factory()->create();
        $order = $this->orderWithLine($category, 'Field recorder', 300, 1);
        $item = $order->items()->firstOrFail();
        $productId = VendorInventory::query()->findOrFail($item->vendor_inventory_id)->variant->product_id;

        foreach ([[5, true], [4, true], [2, false]] as [$rating, $approved]) {
            $line = OrderItem::factory()->create(['sub_order_id' => $order->subOrders->first()->id]);

            ProductReview::query()->create([
                'product_id' => $productId,
                'user_id' => $order->user_id,
                'order_item_id' => $line->id,
                'rating' => $rating,
                'is_approved' => $approved,
            ]);
        }

        $ratings = $this->dashboard()->ratingDistribution();

        $this->assertSame(3, $ratings['total']);
        $this->assertSame(3.67, $ratings['average']);
        $this->assertSame([5, 4, 3, 2, 1], array_column($ratings['buckets'], 'rating'));
        $this->assertSame([1, 1, 0, 1, 0], array_column($ratings['buckets'], 'count'));
    }

    public function test_attention_queue_counts_each_open_loop(): void
    {
        $category = Category::factory()->create();
        $order = $this->orderWithLine($category, 'Backdrop', 90, 1);

        Product::factory()->create(['status' => ProductStatus::Pending]);
        Order::factory()->create(['payment_status' => PaymentStatus::Pending]);

        $order->forceFill([
            'cancellation_requested_at' => CarbonImmutable::now()->subHour(),
            'cancellation_reason' => 'Changed my mind.',
        ])->save();

        $payment = Payment::query()->create([
            'order_id' => $order->id,
            'gateway_name' => 'sandbox',
            'amount' => $order->grand_total,
            'status' => PaymentStatus::Paid->value,
        ]);
        Refund::query()->create([
            'payment_id' => $payment->id,
            'sub_order_id' => $order->subOrders->first()->id,
            'requested_by_user_id' => $order->user_id,
            'amount' => 10,
            'status' => 'pending',
        ]);

        $item = $order->items()->firstOrFail();
        ProductReview::query()->create([
            'product_id' => VendorInventory::query()->findOrFail($item->vendor_inventory_id)->variant->product_id,
            'user_id' => $order->user_id,
            'order_item_id' => $item->id,
            'rating' => 3,
            'is_approved' => false,
        ]);

        ContactMessage::query()->create([
            'name' => 'Nadia Farooq',
            'email' => 'nadia@example.com',
            'message' => 'Is next-day delivery available?',
            'status' => ContactMessageStatus::New,
        ]);

        VendorInventory::factory()->create(['quantity' => 0]);
        VendorInventory::factory()->create(['quantity' => 2]);

        $this->assertSame([
            'products_pending' => 1,
            'unpaid_orders' => 1,
            'cancellations' => 1,
            'refunds_pending' => 1,
            'reviews_unapproved' => 1,
            'messages_new' => 1,
            'low_stock' => 2,
            'out_of_stock' => 1,
        ], $this->dashboard()->attentionQueue());
    }

    public function test_range_series_returns_one_bucket_per_point_for_each_range(): void
    {
        $category = Category::factory()->create();
        $this->orderWithLine($category, 'Cardigan', 150, 2);

        $this->assertCount(24, $this->dashboard()->rangeSeries('1D')['labels']);
        $this->assertCount(5, $this->dashboard()->rangeSeries('5D')['labels']);
        $this->assertCount(30, $this->dashboard()->rangeSeries('1M')['labels']);
        $this->assertCount(12, $this->dashboard()->rangeSeries('1Y')['labels']);

        $series = $this->dashboard()->rangeSeries('5D');

        $this->assertSame([
            'revenue' => [0.0, 0.0, 0.0, 0.0, 300.0],
            'orders' => [0, 0, 0, 0, 1],
            'aov' => [0.0, 0.0, 0.0, 0.0, 300.0],
        ], [
            'revenue' => $series['revenue'],
            'orders' => $series['orders'],
            'aov' => $series['aov'],
        ]);
    }

    public function test_the_panel_reads_the_same_figures_as_the_api(): void
    {
        $category = Category::factory()->create();
        $this->orderWithLine($category, 'Sofa cover', 120, 2);
        Order::factory()->create(['payment_status' => PaymentStatus::Pending, 'grand_total' => 5000]);

        $cards = $this->dashboard()->cards();

        $this->actingAs($this->admin(), 'web')
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Revenue &amp; Order Volume', false)
            ->assertSee('Needs attention', false)
            ->assertSee('Weekly Rhythm', false)
            ->assertSee('Customer Satisfaction', false)
            ->assertSee('Sofa cover', false)
            ->assertSee('chart.js@4.4.1', false);

        $response = $this->actingAs($this->admin(), 'sanctum')
            ->getJson('/api/v1/admin/dashboard')
            ->assertOk();

        // Equal by value, not by type: a whole currency amount comes back through the
        // JSON layer as an int, which is the same figure the panel was handed.
        $this->assertEquals($cards['aov_total'], $response->json('data.cards.aov_total'));
        $this->assertEquals($cards['units_sold_total'], $response->json('data.cards.units_sold_total'));
    }

    public function test_the_range_endpoint_serves_the_combo_chart_and_ignores_unknown_ranges(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin, 'web')
            ->getJson(route('admin.dashboard.analytics', ['range' => '1Y']))
            ->assertOk()
            ->assertJsonStructure(['labels', 'revenue', 'orders', 'aov'])
            ->assertJsonCount(12, 'labels');

        // An arbitrary range must not reach the query layer; it lands on the default.
        $this->actingAs($admin, 'web')
            ->getJson(route('admin.dashboard.analytics', ['range' => 'bogus']))
            ->assertOk()
            ->assertJsonCount(5, 'labels');
    }

    public function test_widgets_stay_empty_rather_than_erroring_before_the_first_order(): void
    {
        $this->assertSame([], $this->dashboard()->salesByCategory());
        $this->assertSame([], $this->dashboard()->topProducts());
        $this->assertSame([], $this->dashboard()->topCustomers());
        $this->assertSame(0.0, $this->dashboard()->cards()['aov_total']);
        $this->assertSame(0, $this->dashboard()->ratingDistribution()['total']);
        $this->assertSame(7, count($this->dashboard()->weeklyRhythm()));

        $this->actingAs($this->admin(), 'web')->get(route('admin.dashboard'))->assertOk();
    }
}
