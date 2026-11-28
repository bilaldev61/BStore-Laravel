@extends('layouts.admin')

@section('title', 'Order '.$order->order_number)

@section('styles')
@include('admin.partials.list-styles')
<style>
    .two-column {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 20px;
        align-items: start;
    }

    .detail-list {
        display: flex;
        flex-direction: column;
        gap: 10px;
        font-size: 14px;
        color: var(--admin-dark);
    }

    .detail-list div {
        display: flex;
        justify-content: space-between;
        gap: 12px;
        border-bottom: 1px dashed var(--admin-line);
        padding-bottom: 8px;
    }

    .detail-list span:first-child {
        color: var(--admin-text-gray);
    }

    .timeline {
        list-style: none;
        display: flex;
        flex-direction: column;
        gap: 10px;
        margin: 0;
        padding: 0;
    }

    .timeline li {
        position: relative;
        background: var(--admin-bg);
        border: 1px solid var(--admin-line);
        border-radius: 12px;
        padding: 10px 14px 10px 30px;
        font-size: 13px;
        color: var(--admin-fg-muted);
    }

    .timeline li::before {
        content: '';
        position: absolute;
        left: 12px;
        top: 15px;
        width: 8px;
        height: 8px;
        border-radius: 50%;
        background: var(--admin-primary);
        box-shadow: 0 0 0 3px var(--admin-primary-soft);
    }

    @media (max-width: 900px) {
        .two-column {
            grid-template-columns: 1fr;
        }
    }
</style>
@endsection

@section('content')
<div class="page-header">
    <div class="page-title">
        <h1>Order #{{ $order->order_number }}</h1>
        <p>
            Placed {{ $order->created_at?->format('M d, Y H:i') }} by {{ $order->user?->name ?? 'a deleted account' }}.
            {{ number_format($order->subOrders->sum(fn ($sub) => $sub->items->sum('quantity'))) }} units across
            {{ $order->subOrders->count() }} sub-order(s).
        </p>
    </div>
    <a href="{{ route('admin.orders') }}" class="btn-ghost-admin" style="text-decoration:none;">Back to list</a>
</div>

@include('admin.partials.flash')

<div class="two-column">
    <div class="data-card">
        <h3 style="margin-bottom:16px; color: var(--admin-dark);">Summary</h3>
        <div class="detail-list">
            <div><span>Order status</span><span class="status-badge status-{{ $order->status->value }}">{{ ucfirst($order->status->value) }}</span></div>
            <div><span>Payment</span><span class="status-badge status-{{ $order->payment_status->value }}">{{ ucfirst(str_replace('_', ' ', $order->payment_status->value)) }}</span></div>
            <div><span>Items</span><span>{{ currency_symbol() }}{{ number_format($order->total_items_price, 2) }}</span></div>
            <div><span>Shipping</span><span>{{ currency_symbol() }}{{ number_format($order->total_shipping_fee, 2) }}</span></div>
            <div><span>Discount</span><span>&minus; {{ currency_symbol() }}{{ number_format($order->discount_total, 2) }}</span></div>
            <div><span>Tax</span><span>{{ currency_symbol() }}{{ number_format($order->tax_total, 2) }}</span></div>
            <div><span>Grand total</span><span class="money">{{ currency_symbol() }}{{ number_format($order->grand_total, 2) }}</span></div>
        </div>

        <h3 style="margin:22px 0 12px; color: var(--admin-dark);">Move the whole order</h3>
        <form method="POST" action="{{ route('admin.orders.status', $order) }}" class="field" style="gap:12px;">
            @csrf
            @method('PATCH')
            <div class="field">
                <label for="status">Status</label>
                <select id="status" name="status">
                    @foreach (\App\Enums\OrderStatus::cases() as $status)
                    <option value="{{ $status->value }}" @selected($order->status === $status)>{{ ucfirst($status->value) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="note">Note for the history</label>
                <textarea id="note" name="note" maxlength="1000" placeholder="Optional"></textarea>
            </div>
            <button type="submit" class="btn-primary-admin" style="width:fit-content;">Update order</button>
        </form>
    </div>

    <div class="data-card">
        <h3 style="margin-bottom:16px; color: var(--admin-dark);">Delivery address</h3>
        @php $address = $order->shipping_address_snapshot; @endphp
        <div class="detail-list">
            @if (is_array($address))
            @foreach ($address as $label => $value)
            <div>
                <span>{{ ucfirst(str_replace('_', ' ', $label)) }}</span>
                <span>{{ is_scalar($value) ? $value : json_encode($value) }}</span>
            </div>
            @endforeach
            @else
            <div><span>Snapshot</span><span>{{ $address }}</span></div>
            @endif
        </div>

        <h3 style="margin:22px 0 12px; color: var(--admin-dark);">Status history</h3>
        <ul class="timeline">
            @forelse ($order->histories()->latest('id')->limit(10)->get() as $history)
            <li>
                <strong>{{ ucfirst($history->to_status ?? 'changed') }}</strong>
                @if ($history->from_status)
                <span class="muted">from {{ $history->from_status }}</span>
                @endif
                by {{ $history->changedBy?->name ?? 'system' }} &middot; {{ $history->created_at?->format('M d, Y H:i') }}
                @if (!empty($history->note))
                <div>{{ $history->note }}</div>
                @endif
            </li>
            @empty
            <li>No status changes recorded yet.</li>
            @endforelse
        </ul>
    </div>
</div>

@if ($order->cancellation_requested_at && $order->status !== \App\Enums\OrderStatus::Cancelled)
<div class="data-card" style="margin-top:20px; border-color: var(--admin-danger);">
    <h3 style="margin-bottom:12px; color: var(--admin-danger);">Cancellation requested</h3>
    <p style="font-size:14px; color: var(--admin-fg-muted); margin-bottom:6px;">
        {{ $order->user?->name ?? 'The customer' }} requested a cancellation on
        {{ $order->cancellation_requested_at?->format('M d, Y H:i') }}.
    </p>
    @if ($order->cancellation_reason)
    <p style="font-size:14px; color: var(--admin-dark); margin-bottom:14px;">Reason: {{ $order->cancellation_reason }}</p>
    @endif
    @if ($order->payment_status === \App\Enums\PaymentStatus::Paid)
    <p style="font-size:13px; color: var(--admin-fg-muted); margin-bottom:14px;">This order is paid &mdash; approving queues a refund on the Returns screen.</p>
    @endif
    <div style="display:flex; gap:10px; flex-wrap:wrap;">
        <form method="POST" action="{{ route('admin.orders.cancellation.approve', $order) }}">
            @csrf
            @method('PATCH')
            <button type="submit" class="btn-primary-admin" style="background: var(--admin-danger); border-color: var(--admin-danger);">Approve cancellation</button>
        </form>
        <form method="POST" action="{{ route('admin.orders.cancellation.reject', $order) }}">
            @csrf
            @method('PATCH')
            <button type="submit" class="btn-ghost-admin" style="text-decoration:none;">Reject request</button>
        </form>
    </div>
</div>
@endif

<div class="data-card" style="margin-top:20px;">
    <h3 style="margin-bottom:16px; color: var(--admin-dark);">Sub-orders</h3>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Sub-order</th>
                    <th>Items</th>
                    <th>Subtotal</th>
                    <th>Shipment</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($order->subOrders as $subOrder)
                <tr>
                    <td><span class="ref-tag">{{ $subOrder->sub_order_number }}</span></td>
                    <td>
                        @foreach ($subOrder->items as $item)
                        <div style="font-size:12px;">{{ $item->quantity }}× {{ $item->product_name_snapshot }}</div>
                        @endforeach
                    </td>
                    <td class="money">{{ currency_symbol() }}{{ number_format($subOrder->subtotal_price, 2) }}</td>
                    <td>
                        @forelse ($subOrder->shipments as $shipment)
                        <div style="font-size:12px;">{{ $shipment->courier_name ?? 'No courier' }}</div>
                        <div class="muted">{{ $shipment->tracking_code ?? 'no tracking code' }}</div>
                        @empty
                        <span class="muted">Not dispatched</span>
                        @endforelse
                    </td>
                    <td>
                        <form method="POST" action="{{ route('admin.sub-orders.status', $subOrder) }}" class="row-form">
                            @csrf
                            @method('PATCH')
                            <select name="status" class="inline-select" aria-label="Status for {{ $subOrder->sub_order_number }}">
                                @foreach (\App\Enums\OrderStatus::cases() as $status)
                                <option value="{{ $status->value }}" @selected($subOrder->status === $status)>{{ ucfirst($status->value) }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="btn-history">Apply</button>
                        </form>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

<div class="data-card" style="margin-top:20px;">
    <h3 style="margin-bottom:16px; color: var(--admin-dark);">Payments</h3>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Gateway</th>
                    <th>Transaction</th>
                    <th>Amount</th>
                    <th>Status</th>
                    <th>Paid at</th>
                    <th>Refunds</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($order->payments as $payment)
                <tr>
                    <td class="strong">{{ $payment->gateway_name }}</td>
                    <td>
                        <div>{{ $payment->transaction_id ?? '—' }}</div>
                        <div class="muted">{{ $payment->reference_id }}</div>
                    </td>
                    <td>{{ currency_symbol() }}{{ number_format($payment->amount, 2) }}</td>
                    <td><span class="status-badge status-{{ $payment->status }}">{{ ucfirst(str_replace('_', ' ', $payment->status)) }}</span></td>
                    <td>{{ $payment->paid_at?->format('M d, Y H:i') ?? 'Not captured' }}</td>
                    <td>
                        @forelse ($payment->refunds as $refund)
                        <div style="font-size:12px;">{{ currency_symbol() }}{{ number_format($refund->amount, 2) }} · {{ $refund->status }}</div>
                        @empty
                        <span class="muted">None</span>
                        @endforelse
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" class="empty-cell">No payment attempt recorded.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection