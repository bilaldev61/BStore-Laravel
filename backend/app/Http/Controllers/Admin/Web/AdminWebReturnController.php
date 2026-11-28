<?php

namespace App\Http\Controllers\Admin\Web;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Refund;
use App\Models\SubOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Returns / refunds screen of the Blade admin panel.
 *
 * The refund model existed with nothing writing to it, so this screen is what makes it
 * real: raise a refund against a paid sub-order, then process or reject it, updating the
 * payment state the same way the gateway confirmation does.
 */
class AdminWebReturnController extends Controller
{
    private const STATUSES = ['pending', 'processed', 'rejected'];

    public function index(Request $request): View
    {
        $status = $request->string('status')->value();
        $search = $request->string('search')->trim()->value();

        $refunds = Refund::query()
            ->with(['payment:id,order_id,amount,status,transaction_id', 'subOrder.vendor:id,store_name', 'requestedBy:id,name,email'])
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($search !== '', fn ($query) => $query->where(
                fn ($inner) => $inner
                    ->where('reason', 'like', "%{$search}%")
                    ->orWhere('gateway_reference', 'like', "%{$search}%")
                    ->orWhereHas('subOrder', fn ($q) => $q->where('sub_order_number', 'like', "%{$search}%")),
            ))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.returns', [
            'refunds' => $refunds,
            'statuses' => self::STATUSES,
            'filters' => ['status' => $status, 'search' => $search],
            'totals' => [
                'count' => Refund::query()->count(),
                'pending' => Refund::query()->where('status', 'pending')->count(),
                'pending_value' => (float) Refund::query()->where('status', 'pending')->sum('amount'),
                'processed_value' => (float) Refund::query()->where('status', 'processed')->sum('amount'),
            ],
            'refundable' => $this->refundableSubOrders(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $payload = $request->validate([
            'sub_order_id' => ['required', 'exists:sub_orders,id'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $subOrder = SubOrder::with('order.payments')->findOrFail($payload['sub_order_id']);

        abort_unless($subOrder->order->payment_status === PaymentStatus::Paid, 422, 'Only a paid order can be refunded.');

        $payment = $subOrder->order->payments()->where('status', PaymentStatus::Paid)->latest('id')->first();

        abort_if($payment === null, 422, 'No captured payment found for this order.');

        Refund::create([
            'payment_id' => $payment->id,
            'sub_order_id' => $subOrder->id,
            'requested_by_user_id' => $request->user()->id,
            'amount' => $payload['amount'],
            'reason' => $payload['reason'],
            'status' => 'pending',
        ]);

        return back()->with('status', "Refund raised for sub-order {$subOrder->sub_order_number}.");
    }

    /**
     * Mark the money as returned and move the payment/order states to match.
     */
    public function process(Request $request, Refund $refund): RedirectResponse
    {
        $decision = $request->string('decision')->value();

        if ($decision === 'rejected') {
            $refund->update(['status' => 'rejected', 'reason' => $refund->reason.' — rejected by '.$request->user()->name]);

            return back()->with('status', 'Refund rejected.');
        }

        DB::transaction(function () use ($refund) {
            $refund->update(['status' => 'processed', 'processed_at' => now()]);

            $payment = $refund->payment;
            $returned = (float) $payment->refunds()->where('status', 'processed')->sum('amount');
            $fullyReturned = $returned >= (float) $payment->amount;

            $payment->update(['status' => $fullyReturned ? PaymentStatus::Refunded : PaymentStatus::PartiallyRefunded]);

            $order = $payment->order;
            $order->update([
                'payment_status' => $fullyReturned ? PaymentStatus::Refunded : PaymentStatus::PartiallyRefunded,
                'status' => $fullyReturned ? OrderStatus::Refunded : $order->status,
            ]);
        });

        return back()->with('status', 'Refund processed and the payment state updated.');
    }

    /**
     * Paid sub-orders that do not have an open refund yet, for the "new refund" picker.
     *
     * @return Collection<int, SubOrder>
     */
    private function refundableSubOrders(): Collection
    {
        return SubOrder::query()
            ->with(['vendor:id,store_name', 'order:id,order_number,grand_total,payment_status'])
            ->whereHas('order', fn ($query) => $query->where('payment_status', PaymentStatus::Paid))
            ->whereDoesntHave('refunds', fn ($query) => $query->whereIn('status', ['pending', 'processed']))
            ->latest('id')
            ->limit(50)
            ->get();
    }
}
