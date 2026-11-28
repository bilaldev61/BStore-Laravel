<?php

namespace App\Http\Controllers\Admin\Web;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateOrderStatusRequest;
use App\Models\Order;
use App\Models\SubOrder;
use App\Services\OrderStatusService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Orders screen of the Blade admin panel.
 *
 * Replaces the order admin API: filters by status, payment and date range, order
 * search, the status pipeline through OrderStatusService (so history rows keep being
 * written the way the storefront expects) and per-store fulfilment on sub-orders.
 */
class AdminWebOrderController extends Controller
{
    public function __construct(private readonly OrderStatusService $statuses) {}

    public function index(Request $request): View
    {
        $search = $request->string('search')->trim()->value();

        $orders = Order::query()
            ->with(['user:id,name,email,phone', 'subOrders.items'])
            ->withCount('items')
            ->when($request->filled('status'), fn($query) => $query->where('status', $request->string('status')->value()))
            ->when($request->string('cancel')->value() === 'requested', fn($query) => $query
                ->whereNotNull('cancellation_requested_at')
                ->where('status', '!=', OrderStatus::Cancelled))
            ->when($request->filled('payment_status'), fn($query) => $query->where('payment_status', $request->string('payment_status')->value()))
            ->when($request->filled('from'), fn($query) => $query->whereDate('created_at', '>=', $request->date('from')))
            ->when($request->filled('to'), fn($query) => $query->whereDate('created_at', '<=', $request->date('to')))
            ->when($search !== '', fn($query) => $query->where(
                fn($inner) => $inner
                    ->where('order_number', 'like', "%{$search}%")
                    ->orWhereHas('user', fn($u) => $u
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")),
            ))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.orders', [
            'orders' => $orders,
            'statuses' => OrderStatus::cases(),
            'paymentStatuses' => PaymentStatus::cases(),
            'filters' => [
                'search' => $search,
                'status' => $request->string('status')->value(),
                'payment_status' => $request->string('payment_status')->value(),
                'cancel' => $request->string('cancel')->value(),
                'from' => $request->string('from')->value(),
                'to' => $request->string('to')->value(),
            ],
            'counts' => [
                'total' => Order::query()->count(),
                'pending' => Order::query()->where('status', OrderStatus::Pending)->count(),
                'processing' => Order::query()->where('status', OrderStatus::Processing)->count(),
                'shipped' => Order::query()->where('status', OrderStatus::Shipped)->count(),
                'delivered' => Order::query()->where('status', OrderStatus::Delivered)->count(),
                'cancelled' => Order::query()->where('status', OrderStatus::Cancelled)->count(),
                'unpaid' => Order::query()->where('payment_status', PaymentStatus::Pending)->count(),
                'cancel_requests' => Order::query()->whereNotNull('cancellation_requested_at')
                    ->where('status', '!=', OrderStatus::Cancelled)->count(),
            ],
            'ordersJson' => $this->historyPayload($orders->getCollection()),
        ]);
    }

    public function show(Order $order): View
    {
        $order->load([
            'user:id,name,email,phone',
            'subOrders.items',
            'subOrders.shipments',
            'subOrders.statusHistories.changedBy:id,name',
            'histories.changedBy:id,name',
            'payments',
        ]);

        return view('admin.order-show', ['order' => $order]);
    }

    /**
     * Move the whole order through the pipeline, the way the API endpoint did.
     */
    public function updateStatus(UpdateOrderStatusRequest $request, Order $order): RedirectResponse
    {
        $status = OrderStatus::from($request->string('status')->value());

        $this->statuses->updateAdmin($order, $status, $request->user(), $request->input('note'));

        return back()->with('status', "Order {$order->order_number} is now {$status->value}.");
    }

    /**
     * Advance a single store's part of the order, leaving the parent untouched;
     * OrderStatusService rolls the parent up when every sub-order agrees.
     */
    public function updateSubOrderStatus(UpdateOrderStatusRequest $request, SubOrder $subOrder): RedirectResponse
    {
        $status = OrderStatus::from($request->string('status')->value());

        $this->statuses->updateVendor($subOrder, $status, $request->user(), $request->input('note'));

        return back()->with('status', "Sub-order {$subOrder->sub_order_number} is now {$status->value}.");
    }

    /**
     * Approve a buyer's cancellation request: cancel the order and queue a refund
     * when it had been paid, reusing the service so history and restock still run.
     */
    public function approveCancellation(Request $request, Order $order): RedirectResponse
    {
        abort_unless($order->cancellation_requested_at !== null, 404);

        $hadPayment = $order->wasPaidOnFile();

        $this->statuses->approveCancellation($order, $request->user());

        return back()->with('status', $hadPayment
            ? "Cancellation approved for {$order->order_number}; a refund was queued on the Returns screen."
            : "Cancellation approved and order {$order->order_number} cancelled.");
    }

    /**
     * Reject a cancellation request, leaving the order on its current path.
     */
    public function rejectCancellation(Request $request, Order $order): RedirectResponse
    {
        abort_unless($order->cancellation_requested_at !== null, 404);

        $order->forceFill(['cancellation_requested_at' => null])->save();

        return back()->with('status', "Cancellation request for {$order->order_number} rejected.");
    }

    /**
     * Detail payload for the drawer, keyed by order id.
     *
     * @param  Collection<int, Order>  $orders
     * @return array<string, mixed>
     */
    private function historyPayload($orders): array
    {
        $payload = [];

        foreach ($orders as $order) {
            $payload[(string) $order->id] = [
                'number' => $order->order_number,
                'customer' => $order->user?->name ?? 'Deleted account',
                'email' => $order->user?->email,
                'status' => $order->status->value,
                'payment' => $order->payment_status->value,
                'date' => $order->created_at?->format('M d, Y H:i'),
                'total' => (float) $order->grand_total,
                'shipping' => (float) $order->total_shipping_fee,
                'discount' => (float) $order->discount_total,
                'address' => $order->shipping_address_snapshot,
                'subOrders' => $order->subOrders->map(fn(SubOrder $sub) => [
                    'number' => $sub->sub_order_number,
                    'status' => $sub->status->value,
                    'subtotal' => (float) $sub->subtotal_price,
                    'shipping' => (float) $sub->shipping_fee,
                    'items' => $sub->items->map(fn($item) => [
                        'name' => $item->product_name_snapshot,
                        'sku' => $item->variant_sku_snapshot,
                        'qty' => $item->quantity,
                        'price' => (float) $item->unit_price,
                    ])->values(),
                ])->values(),
            ];
        }

        return $payload;
    }
}
