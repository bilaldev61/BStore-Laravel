<?php

namespace Database\Seeders;

use App\Enums\ContactMessageStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\ContactMessage;
use App\Models\Order;
use App\Models\ProductReview;
use App\Models\Refund;
use App\Models\SubOrder;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorInventory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Backfills roughly three months of order history so the admin dashboard demos itself.
 *
 * Orders only exist once a buyer checks out, so a fresh clone would otherwise render
 * empty charts. The history is deterministic (fixed RNG seed): the same shape comes
 * back on every `migrate:fresh --seed`, which keeps screenshots and assertions stable.
 *
 * Sold stock is deliberately *not* deducted. These orders are spread backwards over
 * 90 days, and consuming inventory for all of them would leave the demo storefront
 * sold out. `flagStockPressure()` instead marks a few variants low or out of stock
 * on purpose, which is what gives the dashboard's attention queue something to show.
 */
class DemoOrderSeeder extends Seeder
{
    private const SEED = 20261128;

    private const HISTORY_DAYS = 90;

    /** Mirrors PaymentService, which records the configured gateway on every attempt. */
    private const GATEWAY = 'sandbox';

    /**
     * Shoppers beyond the single `test@example.com` buyer, so "top customers" and the
     * returning-buyer metric have a population to rank. Join dates are backdated from
     * the oldest entry, which is what makes the growth trend read as organic.
     *
     * @var list<array{0: string, 1: string}>
     */
    private const CUSTOMERS = [
        ['Amara Nkemdi', 'amara.nkemdi@example.com'],
        ['Tomas Lindqvist', 'tomas.lindqvist@example.com'],
        ['Priya Raghunathan', 'priya.raghunathan@example.com'],
        ['Diego Sandoval', 'diego.sandoval@example.com'],
        ['Hana Kobayashi', 'hana.kobayashi@example.com'],
        ['Musa Adeyemi', 'musa.adeyemi@example.com'],
        ['Elena Petrova', 'elena.petrova@example.com'],
        ['Callum Whitfield', 'callum.whitfield@example.com'],
    ];

    /**
     * @var list<string>
     */
    private const REVIEW_COMMENTS = [
        'Exactly as described, and it arrived early.',
        'Good value for the price. Would order again.',
        'Solid build quality. Packaging could be better.',
        'Took a week to ship but the product itself is fine.',
        'Not what I expected from the photos.',
        'Second one I have bought. Still recommending it.',
    ];

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('Demo orders may only be seeded in local or testing environments.');
        }

        // Live data first: an operator who has taken real orders gets an untouched
        // orders table from `db:seed`, because demo rows would poison every figure.
        if (Order::query()->exists()) {
            return;
        }

        $inventory = VendorInventory::query()
            ->with('variant.product', 'variant.attributeValues.attribute')
            ->get()
            ->filter(fn(VendorInventory $row) => $row->variant?->product !== null)
            ->values();

        // Nothing to sell means the product seeders did not run; stay silent rather
        // than fabricating orphan orders.
        if ($inventory->count() < 3) {
            return;
        }

        mt_srand(self::SEED);

        $buyers = $this->customers();
        $commissionRate = (float) (Vendor::query()->value('commission_rate') ?? 0);
        $sequence = 0;
        $reviewable = [];

        for ($ago = self::HISTORY_DAYS - 1; $ago >= 0; $ago--) {
            $day = CarbonImmutable::now()->subDays($ago)->startOfDay();

            for ($index = 0; $index < $this->ordersPlacedOn($day, $ago); $index++) {
                foreach ($this->placeOrder($day, $ago, $buyers, $inventory, $commissionRate, $sequence++) as $line) {
                    $reviewable[] = $line;
                }
            }
        }

        $this->seedReviews($reviewable);
        $this->seedPendingRefunds();
        $this->seedCancellationRequests();
        $this->seedContactMessages();
        $this->flagStockPressure();
    }

    /**
     * How many orders landed on a given day: a gentle upward slope over the window,
     * weekends busier, with occasional quiet days so the line is not a straight ruler.
     */
    private function ordersPlacedOn(CarbonImmutable $day, int $ago): int
    {
        $progress = 1 - ($ago / self::HISTORY_DAYS);
        $weekend = in_array($day->dayOfWeekIso, [6, 7], true) ? 0.7 : 0;
        $expected = 0.9 + ($progress * 1.6) + $weekend;

        return mt_rand(1, 10) === 1 ? 0 : max(1, (int) round($expected));
    }

    /**
     * Fulfilment and payment state, weighted by how long ago the order was placed.
     * Recent orders are still moving and some are waiting on payment; older ones have
     * finished, which is what keeps revenue and the pending queues both populated.
     *
     * @return array{0: OrderStatus, 1: PaymentStatus}
     */
    private function statusFor(int $ago): array
    {
        $roll = mt_rand(1, 100);

        if ($ago <= 2) {
            return match (true) {
                $roll <= 30 => [OrderStatus::Pending, PaymentStatus::Pending],
                $roll <= 40 => [OrderStatus::Pending, PaymentStatus::Failed],
                $roll <= 60 => [OrderStatus::Confirmed, PaymentStatus::Paid],
                $roll <= 80 => [OrderStatus::Processing, PaymentStatus::Paid],
                default => [OrderStatus::Shipped, PaymentStatus::Paid],
            };
        }

        if ($ago <= 7) {
            return match (true) {
                $roll <= 70 => [OrderStatus::Delivered, PaymentStatus::Paid],
                $roll <= 80 => [OrderStatus::Shipped, PaymentStatus::Paid],
                $roll <= 88 => [OrderStatus::Processing, PaymentStatus::Paid],
                $roll <= 94 => [OrderStatus::Cancelled, PaymentStatus::Refunded],
                default => [OrderStatus::Refunded, PaymentStatus::Refunded],
            };
        }

        return match (true) {
            $roll <= 88 => [OrderStatus::Delivered, PaymentStatus::Paid],
            $roll <= 92 => [OrderStatus::Cancelled, PaymentStatus::Refunded],
            $roll <= 96 => [OrderStatus::Refunded, PaymentStatus::Refunded],
            default => [OrderStatus::Shipped, PaymentStatus::Paid],
        };
    }

    /**
     * Create one order with its sub-orders, items, payment and status trail.
     *
     * @param  list<User>  $buyers
     * @param  \Illuminate\Support\Collection<int, VendorInventory>  $inventory
     * @return list<array{order_item_id: int, product_id: int, user_id: int, placed_at: CarbonImmutable}>
     */
    private function placeOrder(
        CarbonImmutable $day,
        int $ago,
        array $buyers,
        $inventory,
        float $commissionRate,
        int $sequence,
    ): array {
        [$status, $paymentStatus] = $this->statusFor($ago);
        $placedAt = $day->setTime(mt_rand(8, 21), mt_rand(0, 59), mt_rand(0, 59));
        $buyer = $this->pickBuyer($buyers, $placedAt);

        $lines = $inventory->shuffle()->take(mt_rand(1, min(3, $inventory->count())))
            ->map(function (VendorInventory $row) {
                $quantity = mt_rand(1, 10) <= 2 ? 3 : mt_rand(1, 2);
                $unitPrice = (float) $row->effectivePrice();

                return [
                    'inventory' => $row,
                    'unit_price' => $unitPrice,
                    'quantity' => $quantity,
                    'total_price' => round($unitPrice * $quantity, 2),
                ];
            });

        $itemsPrice = round((float) $lines->sum('total_price'), 2);

        $order = Order::query()->create([
            'user_id' => $buyer->id,
            'order_number' => sprintf('ORD-%s-%04d', $placedAt->format('Ymd'), $sequence + 1),
            'shipping_address_snapshot' => $this->addressSnapshot($buyer),
            'total_items_price' => $itemsPrice,
            'total_shipping_fee' => 0,
            'discount_total' => 0,
            'tax_total' => 0,
            'grand_total' => $itemsPrice,
            'currency' => currency_code(),
            'payment_status' => $paymentStatus,
            'status' => $status,
        ]);

        // The timestamps are filled by the model, so the backdated purchase moment
        // has to be written back over them.
        $order->created_at = $placedAt;
        $order->updated_at = $placedAt;
        $order->save();

        $reviewable = [];

        // Group lines by vendor exactly as OrderService does; one store today, but the
        // shape stays right if independent sellers are ever added back.
        foreach ($lines->groupBy(fn(array $line) => $line['inventory']->vendor_id) as $vendorId => $vendorLines) {
            $subtotal = round((float) $vendorLines->sum('total_price'), 2);
            $commission = round($subtotal * $commissionRate / 100, 2);

            $subOrder = SubOrder::query()->create([
                'order_id' => $order->id,
                'vendor_id' => $vendorId,
                'sub_order_number' => sprintf('SUB-%s-%04d', $placedAt->format('Ymd'), $sequence + 1),
                'subtotal_price' => $subtotal,
                'shipping_fee' => 0,
                'commission_rate' => $commissionRate,
                'commission_amount' => $commission,
                'vendor_net_amount' => max(0, $subtotal - $commission),
                'status' => $status,
            ]);

            foreach ($vendorLines as $line) {
                /** @var VendorInventory $stock */
                $stock = $line['inventory'];
                $variant = $stock->variant;

                $itemId = DB::table('order_items')->insertGetId([
                    'sub_order_id' => $subOrder->id,
                    'vendor_inventory_id' => $stock->id,
                    'product_name_snapshot' => (string) $variant->product->name,
                    'variant_sku_snapshot' => (string) $variant->sku,
                    'selected_attributes_snapshot' => json_encode(
                        $variant->attributeValues
                            ->map(fn($value) => ['name' => $value->attribute?->name, 'value' => $value->value])
                            ->all(),
                        JSON_THROW_ON_ERROR,
                    ),
                    'unit_price' => $line['unit_price'],
                    'quantity' => $line['quantity'],
                    'total_price' => $line['total_price'],
                    'created_at' => $placedAt,
                ]);

                $reviewable[] = [
                    'order_item_id' => (int) $itemId,
                    'product_id' => (int) $variant->product_id,
                    'user_id' => (int) $buyer->id,
                    'placed_at' => $placedAt,
                ];
            }
        }

        $this->recordPayment($order, $paymentStatus, $itemsPrice, $placedAt, $sequence);
        $this->recordHistory($order, $status, $placedAt);

        // Only a delivered order earns a review, so the rating widget reflects finished
        // purchases rather than baskets still in transit.
        return $status === OrderStatus::Delivered ? $reviewable : [];
    }

    /**
     * @param  list<User>  $buyers
     * @return User
     */
    private function pickBuyer(array $buyers, CarbonImmutable $at): User
    {
        $eligible = array_values(array_filter($buyers, fn(User $user) => $user->created_at->lte($at)));

        return $eligible === [] ? $buyers[0] : $eligible[mt_rand(0, count($eligible) - 1)];
    }

    /**
     * @return array<string, string>
     */
    private function addressSnapshot(User $buyer): array
    {
        return [
            'title' => 'Home',
            'province' => 'Gretna Green Province',
            'city' => 'Riverton',
            'postal_code' => (string) mt_rand(10000, 99999),
            'address_line' => mt_rand(1, 240) . ' Marsh Lane',
            'recipient_name' => $buyer->name,
            'recipient_phone' => (string) $buyer->phone,
        ];
    }

    /**
     * `payments` has timestamps disabled, so the row is written through the query
     * builder to keep `created_at` on the order date instead of on seed time.
     */
    private function recordPayment(Order $order, PaymentStatus $status, float $amount, CarbonImmutable $at, int $sequence): void
    {
        $settled = in_array($status, [PaymentStatus::Paid, PaymentStatus::PartiallyRefunded, PaymentStatus::Refunded], true);

        DB::table('payments')->insert([
            'order_id' => $order->id,
            'gateway_name' => self::GATEWAY,
            'transaction_id' => 'DEMO-TXN-' . str_pad((string) ($sequence + 1), 6, '0', STR_PAD_LEFT),
            'reference_id' => 'DEMO-REF-' . str_pad((string) ($sequence + 1), 6, '0', STR_PAD_LEFT),
            'amount' => $amount,
            'status' => $settled ? PaymentStatus::Paid->value : $status->value,
            'paid_at' => $settled ? $at : null,
            'created_at' => $at,
        ]);
    }

    /**
     * The status trail an order would have accumulated getting to its current state.
     */
    private function recordHistory(Order $order, OrderStatus $status, CarbonImmutable $at): void
    {
        $trail = match ($status) {
            OrderStatus::Pending => [OrderStatus::Pending],
            OrderStatus::Confirmed => [OrderStatus::Pending, OrderStatus::Confirmed],
            OrderStatus::Processing => [OrderStatus::Pending, OrderStatus::Confirmed, OrderStatus::Processing],
            OrderStatus::Shipped => [OrderStatus::Pending, OrderStatus::Confirmed, OrderStatus::Processing, OrderStatus::Shipped],
            OrderStatus::Delivered => [OrderStatus::Pending, OrderStatus::Confirmed, OrderStatus::Processing, OrderStatus::Shipped, OrderStatus::Delivered],
            OrderStatus::Cancelled => [OrderStatus::Pending, OrderStatus::Cancelled],
            OrderStatus::Refunded => [OrderStatus::Pending, OrderStatus::Confirmed, OrderStatus::Delivered, OrderStatus::Refunded],
        };

        $previous = null;
        $now = CarbonImmutable::now();

        foreach ($trail as $step => $state) {
            $changedAt = $at->addHours(18 * $step);

            DB::table('order_histories')->insert([
                'order_id' => $order->id,
                'from_status' => $previous,
                'to_status' => $state->value,
                'changed_by_user_id' => null,
                'note' => $step === 0 ? 'Order placed.' : null,
                'created_at' => $changedAt->lte($now) ? $changedAt : $now,
            ]);

            $previous = $state->value;
        }
    }

    /**
     * @return list<User>
     */
    private function customers(): array
    {
        $buyers = [];

        foreach (self::CUSTOMERS as $position => [$name, $email]) {
            $user = User::query()->firstWhere('email', $email);

            if ($user === null) {
                $user = User::factory()->create([
                    'name' => $name,
                    'email' => $email,
                    'role' => UserRole::Customer,
                ]);
            }

            // Accounts open progressively across the window instead of all at seed time,
            // otherwise every chart would start on the same day.
            $user->created_at = CarbonImmutable::now()->subDays(self::HISTORY_DAYS - ($position * 9))->startOfDay();
            $user->save();

            $buyers[] = $user;
        }

        // The buyer README points at, so "My orders" is not empty after signing in.
        $demo = User::query()->where('email', 'test@example.com')->first();

        if ($demo !== null) {
            $buyers[] = $demo;
        }

        return $buyers;
    }

    /**
     * Leave reviews on a slice of delivered lines, skewed toward positive ratings but
     * not unanimous, and hold a couple back for the moderation queue.
     *
     * @param  list<array{order_item_id: int, product_id: int, user_id: int, placed_at: CarbonImmutable}>  $lines
     */
    private function seedReviews(array $lines): void
    {
        if ($lines === []) {
            return;
        }

        $shuffled = $lines;
        shuffle($shuffled);
        $take = (int) floor(count($shuffled) * 0.3);

        foreach (array_slice($shuffled, 0, $take) as $index => $line) {
            $approved = ! in_array($index, [0, 1], true);

            $review = ProductReview::query()->create([
                'product_id' => $line['product_id'],
                'user_id' => $line['user_id'],
                'order_item_id' => $line['order_item_id'],
                'rating' => $this->rating(),
                'comment' => self::REVIEW_COMMENTS[$index % count(self::REVIEW_COMMENTS)],
                'is_approved' => $approved,
            ]);

            $reviewedAt = $line['placed_at']->addDays(mt_rand(1, 6));

            $review->created_at = $reviewedAt;
            $review->updated_at = $reviewedAt;
            $review->save();
        }
    }

    /**
     * Skewed toward satisfied buyers but never unanimous, so the histogram has shape.
     */
    private function rating(): int
    {
        $roll = mt_rand(1, 100);

        return match (true) {
            $roll <= 52 => 5,
            $roll <= 78 => 4,
            $roll <= 90 => 3,
            $roll <= 96 => 2,
            default => 1,
        };
    }

    /**
     * A few refunds awaiting a decision. Marking the payment partially refunded keeps
     * the order inside the revenue definition, which is how a real partial refund reads.
     */
    private function seedPendingRefunds(): void
    {
        $paid = DB::table('payments')
            ->where('status', PaymentStatus::Paid->value)
            ->orderByDesc('id')
            ->limit(3)
            ->get(['id', 'order_id', 'amount']);

        foreach ($paid as $payment) {
            Refund::query()->create([
                'payment_id' => $payment->id,
                'sub_order_id' => DB::table('sub_orders')->where('order_id', $payment->order_id)->value('id'),
                'requested_by_user_id' => DB::table('orders')->where('id', $payment->order_id)->value('user_id'),
                'amount' => round((float) $payment->amount * 0.25, 2),
                'reason' => 'Item arrived damaged; replacement sent and partial refund requested.',
                'status' => 'pending',
            ]);

            DB::table('payments')
                ->where('id', $payment->id)
                ->update(['status' => PaymentStatus::PartiallyRefunded->value]);

            DB::table('orders')
                ->where('id', $payment->order_id)
                ->update(['payment_status' => PaymentStatus::PartiallyRefunded->value]);
        }
    }

    /**
     * Open cancellation requests on orders that have not shipped yet, which is exactly
     * the state the panel's cancellation approval screen expects to act on.
     */
    private function seedCancellationRequests(): void
    {
        $orders = Order::query()
            ->whereIn('status', [OrderStatus::Pending, OrderStatus::Confirmed, OrderStatus::Processing])
            ->whereNull('cancellation_requested_at')
            ->latest('id')
            ->limit(2)
            ->get();

        foreach ($orders as $order) {
            $requestedAt = $order->created_at->addHours(6);

            // Not fillable on purpose: only the cancellation flow sets it in the app.
            $order->forceFill([
                'cancellation_requested_at' => $requestedAt,
                'cancellation_reason' => 'Ordered the wrong variant by mistake.',
            ])->save();
        }
    }

    private function seedContactMessages(): void
    {
        /**
         * @var list<array{0: string, 1: string, 2: string, 3: string, 4: ContactMessageStatus}>
         */
        $messages = [
            ['Nadia Farooq', 'nadia.farooq@example.com', 'Delivery window question', 'Is next-day delivery available in Riverton yet?', ContactMessageStatus::New],
            ['Owen Blake', 'owen.blake@example.com', 'Invoice for a business order', 'I need a VAT invoice for order from last month.', ContactMessageStatus::New],
            ['Sofia Marchetti', 'sofia.marchetti@example.com', 'Return label', 'How do I get a return label for the linen coat?', ContactMessageStatus::New],
            ['Peter Nowak', 'peter.nowak@example.com', 'Stock enquiry', 'Will the mirrorless bodies be back in stock this month?', ContactMessageStatus::Replied],
            ['Grace Umeh', 'grace.umeh@example.com', 'Payment did not complete', 'My card was charged but the order still shows pending.', ContactMessageStatus::Replied],
        ];

        $admin = User::query()->where('role', UserRole::Admin)->first();

        foreach ($messages as $index => [$name, $email, $subject, $body, $status]) {
            $sentAt = CarbonImmutable::now()->subDays(count($messages) - $index)->setTime(10, 30);

            $message = ContactMessage::query()->create([
                'name' => $name,
                'email' => $email,
                'phone' => (string) mt_rand(1000000000, 1999999999),
                'subject' => $subject,
                'message' => $body,
                'status' => $status,
                'reply' => $status === ContactMessageStatus::Replied ? 'Replied by email with the details you asked for.' : null,
                'replied_at' => $status === ContactMessageStatus::Replied ? $sentAt->addHours(4) : null,
                'replied_by_user_id' => $status === ContactMessageStatus::Replied ? $admin?->id : null,
            ]);

            $message->created_at = $sentAt;
            $message->updated_at = $sentAt;
            $message->save();
        }
    }

    /**
     * Give the attention queue something real to report: a couple of variants sold out
     * and a few running short, without emptying the storefront.
     */
    private function flagStockPressure(): void
    {
        // A product card derives its price from the cheapest *purchasable* variant, so
        // selling out the only variant of a product removes the price entirely and the
        // storefront reads "Select a variant to see the price" on a product that is
        // simply out of stock. Sell-outs therefore land on products that keep at least
        // one buyable variant behind.
        $soldOut = VendorInventory::query()
            ->where('quantity', '>', 5)
            ->whereHas('variant.product.variants', fn($query) => $query->where('is_active', true), '>', 1)
            ->orderByDesc('id')
            ->limit(2)
            ->get();

        foreach ($soldOut as $inventory) {
            $inventory->forceFill(['quantity' => 0])->save();
        }

        // Low stock still leaves the variant purchasable, so it is safe to take from
        // anywhere; the tail of the catalogue keeps the hero products well stocked.
        $runningLow = VendorInventory::query()
            ->where('quantity', '>', 5)
            ->whereNotIn('id', $soldOut->pluck('id')->all())
            ->orderByDesc('id')
            ->limit(3)
            ->get();

        foreach ($runningLow as $inventory) {
            $inventory->forceFill(['quantity' => 2])->save();
        }
    }
}
