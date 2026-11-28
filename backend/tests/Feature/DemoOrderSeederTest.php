<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Product;
use App\Models\SubOrder;
use App\Models\User;
use App\Models\Vendor;
use Database\Seeders\DemoOrderSeeder;
use Database\Seeders\DemoProductSeeder;
use Database\Seeders\PhotographyDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Illuminate\Support\Facades\DB;

/**
 * Guards on the demo order history the dashboard is meant to demo with.
 *
 * The interesting failure mode is not a wrong number, it is the seeder writing over
 * an operator's real orders, so most of this file proves when it stays put.
 */
class DemoOrderSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_refuses_to_run_outside_local_and_testing(): void
    {
        $this->app->instance('env', 'production');

        $this->expectException(\RuntimeException::class);

        app(DemoOrderSeeder::class)->run();
    }

    public function test_it_leaves_existing_orders_alone(): void
    {
        $existing = Order::factory()->create(['order_number' => 'ORD-REAL-1']);

        app(DemoOrderSeeder::class)->run();

        $this->assertSame(1, Order::query()->count());
        $this->assertDatabaseHas('orders', ['id' => $existing->id]);
    }

    public function test_it_stays_quiet_when_the_catalogue_is_empty(): void
    {
        app(DemoOrderSeeder::class)->run();

        $this->assertSame(0, Order::query()->count());
        $this->assertSame(0, DB::table('payments')->count());
    }

    public function test_it_backfills_history_the_dashboard_can_read(): void
    {
        Vendor::factory()->create(['store_name' => 'BStore', 'commission_rate' => 8]);
        $this->seed(DemoProductSeeder::class);
        $buyers = User::query()->count();

        app(DemoOrderSeeder::class)->run();

        // A quarter of a year of trade, enough for every widget to have a shape.
        $this->assertGreaterThan(60, Order::query()->count());
        $this->assertGreaterThan($buyers, User::query()->count(), 'Demo buyers should be created.');

        $oldest = Order::query()->orderBy('created_at')->value('created_at');
        $this->assertLessThanOrEqual(now()->subDays(75), \Illuminate\Support\Carbon::parse($oldest));

        // Every status has to be represented or the pipeline chart shows a fake store.
        $this->assertSame(
            count(OrderStatus::cases()),
            Order::query()->distinct()->count('status'),
        );

        // Each order keeps the full paper trail a checkout would have produced.
        $this->assertSame(
            Order::query()->count(),
            DB::table('payments')->distinct()->count('order_id'),
        );
        $this->assertSame(
            Order::query()->count(),
            SubOrder::query()->distinct()->count('order_id'),
        );
        $this->assertGreaterThan(0, DB::table('order_histories')->count());
        $this->assertGreaterThan(0, DB::table('product_reviews')->count());
        $this->assertGreaterThan(0, DB::table('refunds')->where('status', 'pending')->count());
        $this->assertGreaterThan(0, Order::query()->whereNotNull('cancellation_requested_at')->count());

        // Sold stock is deliberately not deducted; the flagged shortages are the ones
        // the seeder creates on purpose so the attention queue is not blank.
        $this->assertGreaterThan(0, DB::table('vendor_inventories')->where('quantity', '<=', 0)->count());
        $this->assertGreaterThan(
            DB::table('vendor_inventories')->where('quantity', '<=', 0)->count(),
            DB::table('vendor_inventories')->where('quantity', '>', 0)->count(),
            'The storefront must still have products to buy.',
        );
    }

    public function test_running_it_twice_does_not_duplicate_the_history(): void
    {
        Vendor::factory()->create(['store_name' => 'BStore']);
        $this->seed(DemoProductSeeder::class);

        app(DemoOrderSeeder::class)->run();
        $orders = Order::query()->count();

        app(DemoOrderSeeder::class)->run();

        $this->assertSame($orders, Order::query()->count());
    }

    /**
     * The card price is taken from the cheapest *purchasable* variant, so selling out a
     * product's only variant deletes its price and the storefront reads "Select a variant
     * to see the price" on a product that is merely out of stock.
     */
    public function test_the_stock_flags_never_strip_a_product_of_its_listed_price(): void
    {
        Vendor::factory()->create(['store_name' => 'BStore']);
        $this->seed(DemoProductSeeder::class);
        $this->seed(PhotographyDemoSeeder::class);

        app(DemoOrderSeeder::class)->run();

        $priceless = Product::query()
            ->published()
            ->withMin(
                ['inventories as price_from' => fn($query) => $query->purchasable()],
                DB::raw('coalesce(sale_price, price)'),
            )
            ->get()
            ->filter(fn(Product $product) => $product->price_from === null)
            ->pluck('name');

        $this->assertTrue(
            $priceless->isEmpty(),
            'Products lost their price on the storefront: ' . $priceless->implode(', '),
        );

        // And the sell-outs the dashboard is meant to report still exist.
        $this->assertGreaterThan(0, DB::table('vendor_inventories')->where('quantity', '<=', 0)->count());
    }
}
