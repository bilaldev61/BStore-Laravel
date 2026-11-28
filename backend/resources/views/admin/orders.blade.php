@extends('layouts.admin')

@section('title', 'Manage Orders')

@section('styles')
@include('admin.partials.list-styles')
<style>
    .pipeline {
        display: flex;
        gap: 8px;
        flex-wrap: wrap;
        margin-bottom: 20px;
    }

    .pipeline a {
        padding: 8px 14px;
        border-radius: 50px;
        border: 1px solid var(--admin-line);
        background: #fff;
        font-size: 12px;
        font-weight: 600;
        color: var(--admin-fg-muted);
        text-decoration: none;
    }

    .pipeline a.on {
        background: var(--admin-primary);
        border-color: var(--admin-primary);
        color: #fff;
    }
</style>
@endsection

@section('content')
<div class="page-header">
    <div class="page-title">
        <h1>Orders</h1>
        <p>{{ number_format($counts['total']) }} orders placed. {{ number_format($counts['unpaid']) }} still waiting for payment.</p>
    </div>
</div>

@include('admin.partials.flash')

<div class="pipeline">
    <a href="{{ route('admin.orders') }}" class="{{ $filters['status'] === '' && $filters['payment_status'] === '' && $filters['cancel'] === '' ? 'on' : '' }}">All</a>
    @foreach ($statuses as $status)
    <a href="{{ route('admin.orders', ['status' => $status->value]) }}" class="{{ $filters['status'] === $status->value ? 'on' : '' }}">
        {{ ucfirst($status->value) }} ({{ number_format($counts[$status->value] ?? 0) }})
    </a>
    @endforeach
    <a href="{{ route('admin.orders', ['payment_status' => 'pending']) }}" class="{{ $filters['payment_status'] === 'pending' ? 'on' : '' }}">
        Unpaid ({{ number_format($counts['unpaid']) }})
    </a>
    <a href="{{ route('admin.orders', ['cancel' => 'requested']) }}" class="{{ $filters['cancel'] === 'requested' ? 'on' : '' }}">
        Cancellation requests ({{ number_format($counts['cancel_requests']) }})
    </a>
</div>

<div class="data-card">
    <form method="GET" action="{{ route('admin.orders') }}" class="filter-bar">
        <div class="filter-field">
            <label for="search">Search</label>
            <input type="search" id="search" name="search" value="{{ $filters['search'] }}" placeholder="Order number or customer">
        </div>
        <div class="filter-field">
            <label for="status">Status</label>
            <select id="status" name="status">
                <option value="">Any status</option>
                @foreach ($statuses as $status)
                <option value="{{ $status->value }}" @selected($filters['status']===$status->value)>{{ ucfirst($status->value) }}</option>
                @endforeach
            </select>
        </div>
        <div class="filter-field">
            <label for="payment_status">Payment</label>
            <select id="payment_status" name="payment_status">
                <option value="">Any payment state</option>
                @foreach ($paymentStatuses as $paymentStatus)
                <option value="{{ $paymentStatus->value }}" @selected($filters['payment_status']===$paymentStatus->value)>{{ ucfirst(str_replace('_', ' ', $paymentStatus->value)) }}</option>
                @endforeach
            </select>
        </div>
        <div class="filter-field">
            <label for="from">From</label>
            <input type="date" id="from" name="from" value="{{ $filters['from'] }}">
        </div>
        <div class="filter-field">
            <label for="to">To</label>
            <input type="date" id="to" name="to" value="{{ $filters['to'] }}">
        </div>
        <button type="submit" class="btn-primary-admin">Filter</button>
        <a href="{{ route('admin.orders') }}" class="btn-ghost-admin" style="text-decoration:none;">Reset</a>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Order</th>
                    <th>Customer</th>
                    <th>Sub-orders</th>
                    <th>Total</th>
                    <th>Payment</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($orders as $order)
                <tr>
                    <td>
                        <div class="strong">#{{ $order->order_number }}</div>
                        <div class="muted">{{ $order->created_at?->format('M d, Y H:i') }}</div>
                        <div class="muted">{{ number_format($order->items_count) }} items</div>
                    </td>
                    <td>
                        <div>{{ $order->user?->name ?? 'Deleted account' }}</div>
                        <div class="muted">{{ $order->user?->email }}</div>
                    </td>
                    <td>
                        @forelse ($order->subOrders as $subOrder)
                        <span class="ref-tag">{{ $subOrder->sub_order_number }}</span>
                        @empty
                        <span class="muted">&mdash;</span>
                        @endforelse
                    </td>
                    <td class="money">{{ currency_symbol() }}{{ number_format($order->grand_total, 2) }}</td>
                    <td>
                        <span class="status-badge status-{{ $order->payment_status->value }}">
                            {{ ucfirst(str_replace('_', ' ', $order->payment_status->value)) }}
                        </span>
                    </td>
                    <td>
                        <form method="POST" action="{{ route('admin.orders.status', $order) }}" class="row-form">
                            @csrf
                            @method('PATCH')
                            <select name="status" class="inline-select" aria-label="Status for order {{ $order->order_number }}">
                                @foreach ($statuses as $status)
                                <option value="{{ $status->value }}" @selected($order->status === $status)>{{ ucfirst($status->value) }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="btn-history">Apply</button>
                        </form>
                        <div style="margin-top:6px;">
                            <span class="status-badge status-{{ $order->status->value }}">{{ ucfirst($order->status->value) }}</span>
                        </div>
                        @if ($order->cancellation_requested_at && $order->status !== \App\Enums\OrderStatus::Cancelled)
                        <div style="margin-top:6px;">
                            <span class="status-badge status-cancelled" title="{{ $order->cancellation_reason }}">Cancellation requested</span>
                        </div>
                        @endif
                    </td>
                    <td>
                        <div style="display:flex; gap:8px;">
                            <button type="button" class="btn-history" onclick="openOrder({{ $order->id }})">View</button>
                            <a href="{{ route('admin.orders.show', $order) }}" class="btn-ghost-admin" style="text-decoration:none;">Full page</a>
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="7" class="empty-cell">No order matches this filter.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @include('admin.partials.pager', ['items' => $orders])
</div>

<div class="drawer-overlay" id="drawer-overlay" onclick="closeOrder()"></div>
<div class="drawer" id="drawer">
    <div class="drawer-header">
        <h2 id="drawer-title">Order</h2>
        <button class="drawer-close" onclick="closeOrder()" aria-label="Close">&#10005;</button>
    </div>
    <div class="drawer-body" id="drawer-body"></div>
</div>

<script>
    const symbol = @json(currency_symbol());
    const orders = @json($ordersJson);

    function money(value) {
        return symbol + Number(value ?? 0).toFixed(2);
    }

    function openOrder(id) {
        const order = orders[id];
        if (!order) return;

        document.getElementById('drawer-title').textContent = 'Order #' + order.number;

        let html = `
        <div class="drawer-stats">
            <div class="drawer-stat">
                <div class="drawer-stat-value is-money">${money(order.total)}</div>
                <div class="drawer-stat-label">Grand total</div>
            </div>
            <div class="drawer-stat">
                <div class="drawer-stat-value is-count">${order.subOrders.length}</div>
                <div class="drawer-stat-label">Sub-orders</div>
            </div>
        </div>
        <div class="drawer-section-title">Customer</div>
        <div class="drawer-card">
            <div class="drawer-row"><span>${order.customer}</span><span>${order.email ?? ''}</span></div>
            <div class="drawer-row"><span>Placed</span><span>${order.date}</span></div>
            <div class="drawer-row"><span>Payment</span><span>${order.payment.replace('_', ' ')}</span></div>
            <div class="drawer-row"><span>Shipping</span><span>${money(order.shipping)}</span></div>
            <div class="drawer-row"><span>Discount</span><span>${money(order.discount)}</span></div>
        </div>
        <div class="drawer-section-title">Delivery address</div>
        <div class="drawer-card">
            <div class="drawer-row"><span>${typeof order.address === 'string' ? order.address : (order.address?.title ?? 'Stored snapshot')}</span></div>
        </div>
        <div class="drawer-section-title">Sub-orders</div>`;

        order.subOrders.forEach(sub => {
            const items = sub.items.map(item => `
            <div class="drawer-row">
                <span>${item.qty}× ${item.name}${item.sku ? ' (' + item.sku + ')' : ''}</span>
                <span>${money(item.price * item.qty)}</span>
            </div>`).join('');

            html += `
            <div class="drawer-card">
                <div class="drawer-row">
                    <strong>${sub.number}</strong>
                    <span class="status-badge status-${sub.status}">${sub.status}</span>
                </div>
                ${items}
                <div class="drawer-total"><span>Subtotal</span><span>${money(sub.subtotal)}</span></div>
            </div>`;
        });

        document.getElementById('drawer-body').innerHTML = html;
        document.getElementById('drawer-overlay').classList.add('active');
        document.getElementById('drawer').classList.add('active');
    }

    function closeOrder() {
        document.getElementById('drawer-overlay').classList.remove('active');
        document.getElementById('drawer').classList.remove('active');
    }
</script>
@endsection