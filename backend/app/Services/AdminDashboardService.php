<?php

namespace App\Services;

use App\Enums\ContactMessageStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Enums\UserRole;
use App\Enums\VendorStatus;
use App\Models\ContactMessage;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\Refund;
use App\Models\SubOrder;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorInventory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class AdminDashboardService
{
    private const REVENUE_PAYMENT_STATUSES = [PaymentStatus::Paid, PaymentStatus::PartiallyRefunded];

    /**
     * Build the whole overview in one pass so the panel needs a single request.
     *
     * @return array<string, mixed>
     */
    public function overview(int $trendDays = 14): array
    {
        return [
            'cards' => $this->cards(),
            'revenue_trend' => $this->revenueTrend($trendDays),
            'order_status_breakdown' => $this->orderStatusBreakdown(),
            'sales_by_category' => $this->salesByCategory(),
            'weekly_rhythm' => $this->weeklyRhythm(),
            'top_products' => $this->topProducts(),
            'top_customers' => $this->topCustomers(),
            'rating_distribution' => $this->ratingDistribution(),
            'top_vendors' => $this->topVendors(),
            'recent_orders' => $this->recentOrders(),
            'pending_queues' => $this->pendingQueues(),
            'attention' => $this->attentionQueue(),
        ];
    }

    /**
     * Headline numbers for the dashboard cards.
     *
     * @return array<string, mixed>
     */
    public function cards(): array
    {
        $revenueQuery = $this->revenueQuery();
        $today = CarbonImmutable::today();

        return [
            'revenue_total' => (float) $revenueQuery->clone()->sum('grand_total'),
            'revenue_today' => (float) $revenueQuery->clone()->where('created_at', '>=', $today)->sum('grand_total'),
            'revenue_30_days' => (float) $revenueQuery->clone()->where('created_at', '>=', $today->subDays(29))->sum('grand_total'),
            'orders_total' => Order::query()->count(),
            'orders_today' => Order::query()->where('created_at', '>=', $today)->count(),
            'customers_total' => User::query()->where('role', UserRole::Customer)->count(),
            'vendors_total' => Vendor::query()->count(),
            'vendors_pending' => Vendor::query()->where('status', VendorStatus::Pending)->count(),
            'products_total' => Product::query()->count(),
            'products_pending' => Product::query()->where('status', ProductStatus::Pending)->count(),
            'low_stock_variants' => $this->lowStockVariants(),
            'inventory_units' => (int) VendorInventory::query()->where('is_available', true)->sum('quantity'),
            'inventory_value' => (float) VendorInventory::query()
                ->where('is_available', true)
                ->sum(DB::raw('quantity * COALESCE(sale_price, price)')),
            'out_of_stock' => (int) VendorInventory::query()->where('quantity', '<=', 0)->count(),
            // Average order value tells more than revenue alone: the same total can
            // come from a few large baskets or many small ones.
            'aov_total' => $this->averageOrderValue(),
            'aov_30_days' => $this->averageOrderValue($today->subDays(29)),
            'units_sold_total' => (int) OrderItem::query()
                ->whereHas('subOrder.order', fn($order) => $this->applyRevenueFilter($order))
                ->sum('quantity'),
            'new_customers_30_days' => User::query()
                ->where('role', UserRole::Customer)
                ->where('created_at', '>=', $today->subDays(29))
                ->count(),
            // Buyers with more than one paid order: the closest thing to loyalty the
            // marketplace records without a separate tracking table.
            'returning_customers' => (int) DB::table('orders')
                ->whereIn('payment_status', $this->revenueStatusValues())
                ->whereNull('deleted_at')
                ->groupBy('user_id')
                ->havingRaw('count(*) > 1')
                ->count(),
        ];
    }

    /**
     * Mean basket value across orders whose payment landed.
     */
    private function averageOrderValue(?CarbonImmutable $since = null): float
    {
        $query = $this->revenueQuery();

        if ($since !== null) {
            $query->where('created_at', '>=', $since);
        }

        $orders = (int) $query->clone()->count();

        return $orders === 0 ? 0.0 : round((float) $query->clone()->sum('grand_total') / $orders, 2);
    }

    /**
     * Daily paid revenue for the trailing window, including empty days.
     *
     * @return array<int, array{date: string, revenue: float, orders: int, aov: float}>
     */
    private function revenueTrend(int $days): array
    {
        $start = CarbonImmutable::today()->subDays(max($days, 1) - 1);

        $rows = $this->revenueQuery()
            ->where('created_at', '>=', $start)
            ->get(['created_at', 'grand_total'])
            ->groupBy(fn(Order $order) => $order->created_at->toDateString())
            ->map(fn($group) => [
                'revenue' => (float) $group->sum(fn(Order $order) => (float) $order->grand_total),
                'orders' => $group->count(),
            ]);

        $trend = [];

        for ($offset = 0; $offset < max($days, 1); $offset++) {
            $date = $start->addDays($offset)->toDateString();
            $bucket = $rows->get($date);
            $revenue = $bucket['revenue'] ?? 0.0;
            $orders = $bucket['orders'] ?? 0;

            $trend[] = [
                'date' => $date,
                'revenue' => $revenue,
                'orders' => $orders,
                'aov' => $orders === 0 ? 0.0 : round($revenue / $orders, 2),
            ];
        }

        return $trend;
    }

    /**
     * Paid revenue, order count and mean basket for the panel's range buttons.
     *
     * `1D` buckets by hour (a daily bucket would be a single bar), `1Y` by month,
     * anything else by day. All orders in the window are read in one query and
     * bucketed in PHP, so switching a range costs one request instead of 24.
     *
     * @return array{labels: list<string>, revenue: list<float>, orders: list<int>, aov: list<float>}
     */
    public function rangeSeries(string $range): array
    {
        $now = CarbonImmutable::now();
        $slots = [];

        if ($range === '1D') {
            for ($hour = 23; $hour >= 0; $hour--) {
                $slot = $now->subHours($hour);
                $slots[] = [
                    'label' => $slot->format('H:00'),
                    'key' => $slot->format('Y-m-d-H'),
                    'start' => $slot->startOfHour(),
                    'end' => $slot->endOfHour(),
                ];
            }
        } elseif ($range === '1Y') {
            for ($offset = 11; $offset >= 0; $offset--) {
                $month = $now->subMonthsNoOverflow($offset);
                $slots[] = [
                    'label' => $month->format('M Y'),
                    'key' => $month->format('Y-m'),
                    'start' => $month->startOfMonth(),
                    'end' => $month->endOfMonth(),
                ];
            }
        } else {
            $days = $range === '1M' ? 30 : 5;

            for ($offset = $days - 1; $offset >= 0; $offset--) {
                $day = $now->subDays($offset);
                $slots[] = [
                    'label' => $day->format('D j M'),
                    'key' => $day->toDateString(),
                    'start' => $day->startOfDay(),
                    'end' => $day->endOfDay(),
                ];
            }
        }

        $orders = $this->revenueQuery()
            ->where('created_at', '>=', $slots[0]['start'])
            ->where('created_at', '<=', $slots[count($slots) - 1]['end'])
            ->get(['created_at', 'grand_total']);

        $bucketed = $orders->groupBy(fn(Order $order) => match (true) {
            $range === '1D' => $order->created_at->format('Y-m-d-H'),
            $range === '1Y' => $order->created_at->format('Y-m'),
            default => $order->created_at->toDateString(),
        });

        $labels = $revenue = $counts = $aov = [];

        foreach ($slots as $slot) {
            $group = $bucketed->get($slot['key']);
            $total = (float) ($group?->sum(fn(Order $order) => (float) $order->grand_total) ?? 0);
            $size = $group?->count() ?? 0;

            $labels[] = $slot['label'];
            $revenue[] = round($total, 2);
            $counts[] = $size;
            $aov[] = $size === 0 ? 0.0 : round($total / $size, 2);
        }

        return ['labels' => $labels, 'revenue' => $revenue, 'orders' => $counts, 'aov' => $aov];
    }

    /**
     * How many orders sit in each lifecycle status.
     *
     * @return array<int, array{status: string, count: int}>
     */
    public function orderStatusBreakdown(): array
    {
        $counts = Order::query()
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        return collect(OrderStatus::cases())
            ->map(fn(OrderStatus $status) => [
                'status' => $status->value,
                'count' => (int) $counts->get($status->value, 0),
            ])
            ->all();
    }

    /**
     * Vendors ranked by the value they have sold through confirmed sub-orders.
     *
     * @return array<int, array<string, mixed>>
     */
    private function topVendors(int $limit = 5): array
    {
        $revenueStatuses = array_map(
            fn(OrderStatus $status) => $status->value,
            array_filter(OrderStatus::cases(), fn(OrderStatus $status) => ! in_array(
                $status,
                [OrderStatus::Cancelled, OrderStatus::Refunded],
                true,
            )),
        );

        return SubOrder::query()
            ->whereIn('status', $revenueStatuses)
            ->whereHas('order', fn($order) => $order->whereIn('payment_status', self::REVENUE_PAYMENT_STATUSES))
            ->selectRaw('vendor_id, sum(subtotal_price) as gross, sum(commission_amount) as commission, count(*) as orders')
            ->groupBy('vendor_id')
            ->orderByDesc('gross')
            ->limit($limit)
            ->with('vendor:id,store_name,slug')
            ->get()
            ->map(fn(SubOrder $row) => [
                'vendor' => $row->vendor === null ? null : [
                    'id' => $row->vendor->id,
                    'store_name' => $row->vendor->store_name,
                    'slug' => $row->vendor->slug,
                ],
                'gross' => (float) $row->gross,
                'commission' => (float) $row->commission,
                'orders' => (int) $row->orders,
            ])
            ->all();
    }

    /**
     * Most recent orders with the customer and item count attached.
     *
     * @return array<int, array<string, mixed>>
     */
    public function recentOrders(int $limit = 8): array
    {
        return Order::query()
            ->with('user:id,name,email')
            ->withCount('items')
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(fn(Order $order) => [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'status' => $order->status?->value,
                'payment_status' => $order->payment_status?->value,
                'grand_total' => (float) $order->grand_total,
                'items_count' => (int) $order->items_count,
                'customer' => $order->user === null ? null : [
                    'id' => $order->user->id,
                    'name' => $order->user->name,
                    'email' => $order->user->email,
                ],
                'created_at' => $order->created_at?->toIso8601String(),
            ])
            ->all();
    }

    /**
     * Counts of everything waiting on an admin decision.
     *
     * @return array<string, int>
     */
    public function pendingQueues(): array
    {
        return [
            'vendors' => Vendor::query()->where('status', VendorStatus::Pending)->count(),
            'products' => Product::query()->where('status', ProductStatus::Pending)->count(),
            'unpaid_orders' => Order::query()->where('payment_status', PaymentStatus::Pending)->count(),
        ];
    }

    /**
     * A variant is "low" once available stock drops to this threshold or below.
     */
    private function lowStockVariants(int $threshold = 3): int
    {
        return (int) VendorInventory::query()
            ->where('is_available', true)
            ->whereRaw('(quantity - reserved_quantity) <= ?', [$threshold])
            ->count();
    }

    /**
     * Revenue split across the catalogue, so the panel shows what kind of stock
     * is actually moving rather than only which single item sells best.
     *
     * Grouping happens on the live category of the sold variant: a product moved
     * to another category is counted where it now sits, which is what an operator
     * browsing the catalogue expects.
     *
     * @return array<int, array{label: string, revenue: float, units: int}>
     */
    public function salesByCategory(int $days = 30, int $limit = 6): array
    {
        $start = CarbonImmutable::today()->subDays(max($days, 1) - 1);

        return DB::table('order_items')
            ->join('sub_orders', 'sub_orders.id', '=', 'order_items.sub_order_id')
            ->join('orders', 'orders.id', '=', 'sub_orders.order_id')
            ->join('vendor_inventories', 'vendor_inventories.id', '=', 'order_items.vendor_inventory_id')
            ->join('product_variants', 'product_variants.id', '=', 'vendor_inventories.variant_id')
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->join('categories', 'categories.id', '=', 'products.category_id')
            ->whereIn('orders.payment_status', $this->revenueStatusValues())
            ->whereNull('orders.deleted_at')
            ->where('orders.created_at', '>=', $start)
            ->groupBy('categories.id', 'categories.name')
            ->orderByDesc(DB::raw('sum(order_items.total_price)'))
            ->limit($limit)
            ->get([
                'categories.name as label',
                DB::raw('sum(order_items.total_price) as revenue'),
                DB::raw('sum(order_items.quantity) as units'),
            ])
            ->map(fn($row) => [
                'label' => (string) $row->label,
                'revenue' => (float) $row->revenue,
                'units' => (int) $row->units,
            ])
            ->all();
    }

    /**
     * Paid revenue and order count per weekday over a trailing window.
     *
     * Bucketed in PHP rather than with a SQL date function because the day-of-week
     * numbering differs between SQLite and MySQL, and the panel has to read the
     * same on both.
     *
     * @return array<int, array{day: string, revenue: float, orders: int}>
     */
    public function weeklyRhythm(int $days = 90): array
    {
        $start = CarbonImmutable::today()->subDays(max($days, 1) - 1);

        $grouped = $this->revenueQuery()
            ->where('created_at', '>=', $start)
            ->get(['created_at', 'grand_total'])
            ->groupBy(fn(Order $order) => $order->created_at->dayOfWeekIso);

        $rhythm = [];

        foreach ([1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'] as $iso => $label) {
            $bucket = $grouped->get($iso);

            $rhythm[] = [
                'day' => $label,
                'revenue' => (float) ($bucket?->sum(fn(Order $order) => (float) $order->grand_total) ?? 0),
                'orders' => $bucket?->count() ?? 0,
            ];
        }

        return $rhythm;
    }

    /**
     * Best sellers by units, grouped on the name captured at purchase time so a
     * later rename or deletion never rewrites sales history.
     *
     * @return array<int, array{label: string, units: int, revenue: float}>
     */
    public function topProducts(int $limit = 6): array
    {
        return OrderItem::query()
            ->selectRaw('product_name_snapshot, sum(quantity) as units, sum(total_price) as revenue')
            ->whereHas('subOrder.order', fn($order) => $this->applyRevenueFilter($order))
            ->groupBy('product_name_snapshot')
            ->orderByDesc('units')
            ->limit($limit)
            ->get()
            ->map(fn(OrderItem $row) => [
                'label' => (string) $row->product_name_snapshot,
                'units' => (int) $row->units,
                'revenue' => (float) $row->revenue,
            ])
            ->all();
    }

    /**
     * Buyers ranked by what they have actually paid, for spotting the accounts
     * worth a follow-up.
     *
     * @return array<int, array{name: string, email: string, orders: int, spent: float}>
     */
    public function topCustomers(int $limit = 5, int $days = 90): array
    {
        $start = CarbonImmutable::today()->subDays(max($days, 1) - 1);

        return $this->revenueQuery()
            ->with('user:id,name,email')
            ->where('created_at', '>=', $start)
            ->selectRaw('user_id, count(*) as order_count, sum(grand_total) as spent')
            ->groupBy('user_id')
            ->orderByDesc('spent')
            ->limit($limit)
            ->get()
            ->filter(fn(Order $row) => $row->user !== null)
            ->map(fn(Order $row) => [
                'name' => (string) $row->user->name,
                'email' => (string) $row->user->email,
                'orders' => (int) $row->order_count,
                'spent' => (float) $row->spent,
            ])
            ->all();
    }

    /**
     * Star histogram plus the mean, across every review on record.
     *
     * Unapproved reviews are included on purpose: this widget is for the operator
     * judging product satisfaction, and the moderation backlog has its own counter
     * in the attention queue.
     *
     * @return array{buckets: array<int, array{rating: int, count: int}>, average: float, total: int}
     */
    public function ratingDistribution(): array
    {
        $counts = ProductReview::query()
            ->selectRaw('rating, count(*) as aggregate')
            ->groupBy('rating')
            ->pluck('aggregate', 'rating');

        $total = (int) $counts->sum();
        $weighted = 0;

        $buckets = collect(range(5, 1))->map(function (int $rating) use ($counts, &$weighted) {
            $count = (int) $counts->get($rating, 0);
            $weighted += $rating * $count;

            return ['rating' => $rating, 'count' => $count];
        })->all();

        return [
            'buckets' => $buckets,
            'average' => $total === 0 ? 0.0 : round($weighted / $total, 2),
            'total' => $total,
        ];
    }

    /**
     * Everything waiting on someone with panel access, as plain counts. The view
     * pairs each key with its label and target screen.
     *
     * @return array<string, int>
     */
    public function attentionQueue(): array
    {
        return [
            'products_pending' => Product::query()->where('status', ProductStatus::Pending)->count(),
            'unpaid_orders' => Order::query()->where('payment_status', PaymentStatus::Pending)->count(),
            'cancellations' => Order::query()->whereNotNull('cancellation_requested_at')->count(),
            'refunds_pending' => Refund::query()->where('status', 'pending')->count(),
            'reviews_unapproved' => ProductReview::query()->where('is_approved', false)->count(),
            'messages_new' => ContactMessage::query()->where('status', ContactMessageStatus::New)->count(),
            'low_stock' => $this->lowStockVariants(),
            'out_of_stock' => (int) VendorInventory::query()->where('quantity', '<=', 0)->count(),
        ];
    }

    /**
     * @return list<string>
     */
    private function revenueStatusValues(): array
    {
        return array_map(fn(PaymentStatus $status) => $status->value, self::REVENUE_PAYMENT_STATUSES);
    }

    /**
     * @param  Builder<Order>  $query
     * @return Builder<Order>
     */
    private function applyRevenueFilter(Builder $query): Builder
    {
        return $query->whereIn('payment_status', self::REVENUE_PAYMENT_STATUSES);
    }

    /**
     * Orders whose payment actually landed; revenue never counts failed attempts.
     *
     * @return Builder<Order>
     */
    private function revenueQuery(): Builder
    {
        return Order::query()->whereIn('payment_status', self::REVENUE_PAYMENT_STATUSES);
    }
}
