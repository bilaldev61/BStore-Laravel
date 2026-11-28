@extends('layouts.admin')

@section('title', 'Manage Customers')

@section('styles')
<style>
    .page-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 24px;
        gap: 16px;
        flex-wrap: wrap;
    }

    .page-title h1 {
        font-size: 24px;
        font-weight: 700;
        color: var(--admin-dark);
        margin: 0;
    }

    .page-title p {
        color: #64748B;
        font-size: 14px;
        margin: 4px 0 0;
    }

    .data-card {
        background: white;
        padding: 25px;
        border-radius: 20px;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.03);
    }

    table {
        width: 100%;
        border-collapse: collapse;
    }

    th {
        text-align: left;
        padding: 15px;
        color: #64748B;
        font-weight: 600;
        border-bottom: 1px solid #F1F5F9;
        white-space: nowrap;
    }

    td {
        padding: 15px;
        border-bottom: 1px solid #F1F5F9;
        font-size: 14px;
        vertical-align: middle;
    }

    .table-wrap {
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
    }

    @media (max-width: 640px) {
        .data-card {
            padding: 16px;
        }

        th,
        td {
            padding: 12px;
        }
    }

    .filter-bar {
        display: flex;
        gap: 12px;
        flex-wrap: wrap;
        align-items: end;
        margin-bottom: 20px;
    }

    .filter-field {
        display: flex;
        flex-direction: column;
        gap: 6px;
    }

    .filter-field label {
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .5px;
        color: #94A3B8;
    }

    .filter-field input,
    .filter-field select {
        min-width: 190px;
        padding: 10px 12px;
        border: 1px solid #E2E8F0;
        border-radius: 10px;
        font-family: inherit;
        font-size: 13px;
        color: #1E293B;
        background: #F8FAFC;
    }

    .filter-field input:focus,
    .filter-field select:focus {
        outline: 2px solid var(--admin-primary);
        background: #fff;
    }

    .btn-primary-admin,
    .btn-ghost-admin {
        padding: 10px 16px;
        border-radius: 10px;
        font-size: 13px;
        font-weight: 700;
        cursor: pointer;
        border: 1px solid transparent;
        transition: .2s;
        font-family: inherit;
    }

    .btn-primary-admin {
        background: var(--admin-primary);
        color: #fff;
    }

    .btn-primary-admin:hover {
        filter: brightness(.92);
    }

    .btn-ghost-admin {
        background: #fff;
        color: #475569;
        border-color: #E2E8F0;
    }

    .btn-ghost-admin:hover {
        background: #F1F5F9;
    }

    .btn-history {
        padding: 6px 14px;
        border-radius: 8px;
        border: 1px solid #E2E8F0;
        background: #fff;
        font-size: 13px;
        font-weight: 600;
        color: var(--admin-primary);
        cursor: pointer;
        transition: .2s;
    }

    .btn-history:hover {
        background: var(--admin-primary);
        color: #fff;
    }

    .btn-danger-admin {
        padding: 6px 14px;
        border-radius: 8px;
        border: 1px solid #FCA5A5;
        background: #fff;
        font-size: 13px;
        font-weight: 600;
        color: #EF4444;
        cursor: pointer;
        transition: .2s;
    }

    .btn-danger-admin:hover {
        background: #EF4444;
        color: #fff;
    }

    .role-select {
        padding: 7px 10px;
        border: 1px solid #E2E8F0;
        border-radius: 8px;
        font-size: 12px;
        font-weight: 600;
        color: #1E293B;
        background: #F8FAFC;
        font-family: inherit;
    }

    .row-form {
        display: flex;
        gap: 8px;
        align-items: center;
        flex-wrap: wrap;
    }

    .status-badge {
        padding: 3px 10px;
        border-radius: 50px;
        font-size: 11px;
        font-weight: 600;
        text-transform: capitalize;
        display: inline-block;
    }

    .status-pending {
        background: #FEF3C7;
        color: #92400E;
    }

    .status-confirmed {
        background: #DBEAFE;
        color: #1E40AF;
    }

    .status-processing {
        background: #FEF3C7;
        color: #92400E;
    }

    .status-shipped {
        background: #DBEAFE;
        color: #1E40AF;
    }

    .status-delivered {
        background: #E0E7FF;
        color: #4338CA;
    }

    .status-completed {
        background: #DCFCE7;
        color: #10B981;
    }

    .status-cancelled {
        background: #FEE2E2;
        color: #EF4444;
    }

    .status-refunded {
        background: #EDE9FE;
        color: #6D28D9;
    }

    .status-active {
        background: #DCFCE7;
        color: #10B981;
    }

    .status-inactive {
        background: #F1F5F9;
        color: #64748B;
    }

    .flash {
        padding: 14px 18px;
        border-radius: 12px;
        font-size: 14px;
        font-weight: 600;
        margin-bottom: 18px;
    }

    .flash-ok {
        background: #DCFCE7;
        color: #166534;
        border: 1px solid #86EFAC;
    }

    .flash-error {
        background: #FEE2E2;
        color: #991B1B;
        border: 1px solid #FCA5A5;
    }

    .pager {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        margin-top: 20px;
        font-size: 13px;
        color: #64748B;
    }

    .pager nav {
        display: flex;
        gap: 6px;
    }

    .pager a,
    .pager span.disabled {
        padding: 6px 12px;
        border-radius: 8px;
        border: 1px solid #E2E8F0;
        color: #475569;
        text-decoration: none;
    }

    .pager a:hover {
        background: #F1F5F9;
    }

    .pager span.current {
        background: var(--admin-primary);
        border: 1px solid var(--admin-primary);
        color: #fff;
    }

    /* HISTORY MODAL */
    .history-overlay {
        position: fixed;
        inset: 0;
        background: rgba(0, 0, 0, .5);
        z-index: 9998;
        opacity: 0;
        visibility: hidden;
        transition: all .3s ease;
    }

    .history-overlay.active {
        opacity: 1;
        visibility: visible;
    }

    .history-modal {
        position: fixed;
        top: 0;
        right: -520px;
        width: 500px;
        max-width: 92vw;
        height: 100vh;
        background: #fff;
        z-index: 9999;
        box-shadow: -10px 0 40px rgba(0, 0, 0, .15);
        transition: right .35s cubic-bezier(.4, 0, .2, 1);
        display: flex;
        flex-direction: column;
    }

    .history-modal.active {
        right: 0;
    }

    .hm-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 25px 30px;
        border-bottom: 1px solid #F1F5F9;
    }

    .hm-header h2 {
        font-size: 18px;
        font-weight: 700;
        color: #1E293B;
        margin: 0;
    }

    .hm-close {
        width: 36px;
        height: 36px;
        border: none;
        background: #F1F5F9;
        border-radius: 10px;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 18px;
        color: #64748B;
        transition: .2s;
    }

    .hm-close:hover {
        background: #FEE2E2;
        color: #EF4444;
    }

    .hm-body {
        flex: 1;
        overflow-y: auto;
        padding: 25px 30px;
    }

    .hm-stats {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 12px;
        margin-bottom: 25px;
    }

    .hm-stat {
        background: #F8FAFC;
        border: 1px solid #E2E8F0;
        border-radius: 14px;
        padding: 16px;
        text-align: center;
        box-shadow: 0 1px 2px rgba(15, 23, 42, .04);
    }

    .hm-stat-value {
        font-size: 22px;
        font-weight: 800;
        color: #1E293B;
    }

    .hm-stat-value.is-money {
        color: var(--admin-success);
    }

    .hm-stat-value.is-count {
        color: var(--admin-primary);
    }

    .hm-stat-label {
        font-size: 11px;
        color: #94A3B8;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: .5px;
        margin-top: 4px;
    }

    .hm-section-title {
        font-size: 12px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .5px;
        color: #94A3B8;
        margin-bottom: 12px;
    }

    .hm-order-card {
        background: #F8FAFC;
        border: 1px solid #E2E8F0;
        border-radius: 14px;
        padding: 16px;
        margin-bottom: 12px;
        box-shadow: 0 1px 2px rgba(15, 23, 42, .04);
        transition: box-shadow .15s ease, border-color .15s ease;
    }

    .hm-order-card:hover {
        border-color: #CBD5E1;
        box-shadow: 0 4px 14px rgba(15, 23, 42, .06);
    }

    .hm-order-top {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 10px;
        gap: 10px;
    }

    .hm-order-id {
        font-weight: 700;
        font-size: 13px;
        color: #1E293B;
    }

    .hm-order-date {
        font-size: 12px;
        color: #94A3B8;
        white-space: nowrap;
    }

    .hm-order-item {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 5px 0;
        font-size: 12px;
        gap: 12px;
    }

    .hm-order-item-name {
        color: #64748B;
    }

    .hm-order-item-price {
        font-weight: 700;
        color: #1E293B;
        white-space: nowrap;
    }

    .hm-order-total {
        display: flex;
        justify-content: space-between;
        border-top: 1px solid #E2E8F0;
        padding-top: 8px;
        margin-top: 8px;
        font-weight: 700;
        font-size: 13px;
    }

    .hm-order-total-val {
        color: #10B981;
    }

    .hm-empty {
        text-align: center;
        padding: 30px 0;
        color: #94A3B8;
        font-size: 14px;
    }
</style>
@endsection

@section('content')
<div class="page-header">
    <div class="page-title">
        <h1>Customers</h1>
        <p>{{ number_format($customers->total()) }} customer accounts on the marketplace.</p>
    </div>
</div>

@if (session('status'))
<div class="flash flash-ok">{{ session('status') }}</div>
@endif
@if (session('error'))
<div class="flash flash-error">{{ session('error') }}</div>
@endif
@if ($errors->any())
<div class="flash flash-error">{{ $errors->first() }}</div>
@endif

<div class="data-card">
    <form method="GET" action="{{ route('admin.customers') }}" class="filter-bar">
        <div class="filter-field">
            <label for="search">Search</label>
            <input type="search" id="search" name="search" value="{{ $filters['search'] }}" placeholder="Name, email or phone">
        </div>
        <div class="filter-field">
            <label for="is_active">Status</label>
            <select id="is_active" name="is_active">
                <option value="">Active and disabled</option>
                <option value="1" @selected($filters['is_active']==='1' )>Active only</option>
                <option value="0" @selected($filters['is_active']==='0' )>Disabled only</option>
            </select>
        </div>
        <button type="submit" class="btn-primary-admin">Filter</button>
        <a href="{{ route('admin.customers') }}" class="btn-ghost-admin" style="text-decoration: none;">Reset</a>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Customer</th>
                    <th>Status</th>
                    <th>Joined</th>
                    <th>Orders</th>
                    <th>Paid</th>
                    <th>History</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($customers as $customer)
                <tr>
                    <td>
                        <div style="font-weight: 700; color: #1E293B;">{{ $customer->name }}</div>
                        <div style="font-size: 12px; color: #64748B;">{{ $customer->email }}</div>
                        <div style="font-size: 12px; color: #94A3B8;">{{ $customer->phone ?? 'No phone on file' }}</div>
                    </td>
                    <td>
                        <form method="POST" action="{{ route('admin.customers.update', $customer) }}" class="row-form">
                            @csrf
                            @method('PATCH')
                            <label style="display: flex; align-items: center; gap: 6px; font-size: 12px; color: #475569;">
                                <input type="hidden" name="is_active" value="0">
                                <input type="checkbox" name="is_active" value="1" @checked($customer->is_active)>
                                Active
                            </label>
                            <button type="submit" class="btn-history">Save</button>
                        </form>
                        <div style="margin-top: 8px;">
                            <span class="status-badge {{ $customer->is_active ? 'status-active' : 'status-inactive' }}">
                                {{ $customer->is_active ? 'Active' : 'Disabled' }}
                            </span>
                        </div>
                    </td>
                    <td>{{ $customer->created_at?->format('M d, Y') }}</td>
                    <td><span style="font-weight: 700; color: var(--admin-primary);">{{ number_format($customer->orders_count) }}</span> orders</td>
                    <td style="font-weight: 700; color: #10B981;">{{ currency_symbol() }}{{ number_format($customer->total_spent, 2) }}</td>
                    <td>
                        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                            <button type="button" class="btn-history" onclick="showHistory({{ $customer->id }})">View</button>
                            <form method="POST" action="{{ route('admin.customers.destroy', $customer) }}"
                                onsubmit="return confirm('Delete the account of {{ $customer->name }}? Accounts with existing orders are deactivated instead.');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn-danger-admin">Delete</button>
                            </form>
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" style="text-align: center; color: #94A3B8; padding: 40px 0;">No account matches this filter.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($customers->hasPages())
    <div class="pager">
        <span>Page {{ $customers->currentPage() }} of {{ $customers->lastPage() }}</span>
        <nav>{{ $customers->links('admin.partials.pagination') }}</nav>
    </div>
    @endif
</div>

{{-- HISTORY MODAL --}}
<div class="history-overlay" id="history-overlay" onclick="closeHistory()"></div>
<div class="history-modal" id="history-modal">
    <div class="hm-header">
        <h2 id="hm-title">Customer history</h2>
        <button class="hm-close" onclick="closeHistory()" aria-label="Close">✕</button>
    </div>
    <div class="hm-body" id="hm-body"></div>
</div>

<script>
    const currencySymbol = @json(currency_symbol());
    const customersData = @json($customersJson);

    function showHistory(id) {
        const customer = customersData.find(c => c.id === id);
        if (!customer) return;

        document.getElementById('hm-title').textContent = customer.name + ' — history';

        let html = `
        <div class="hm-stats">
            <div class="hm-stat">
                <div class="hm-stat-value is-count">${customer.orders_count}</div>
                <div class="hm-stat-label">Orders placed</div>
            </div>
            <div class="hm-stat">
                <div class="hm-stat-value is-money">${currencySymbol}${parseFloat(customer.total_spent).toFixed(2)}</div>
                <div class="hm-stat-label">Paid in total</div>
            </div>
        </div>
        <div class="hm-section-title">Last ${customer.orders.length} orders</div>
    `;

        if (customer.orders.length === 0) {
            html += `<div class="hm-empty">This account has not ordered yet.</div>`;
        } else {
            customer.orders.forEach(order => {
                const itemsHtml = order.items.map(item => `
                <div class="hm-order-item">
                    <span class="hm-order-item-name">${item.qty}× ${item.name}</span>
                    <span class="hm-order-item-price">${currencySymbol}${(item.price * item.qty).toFixed(2)}</span>
                </div>
            `).join('');

                html += `
                <div class="hm-order-card">
                    <div class="hm-order-top">
                        <div>
                            <span class="hm-order-id">#${order.number}</span>
                            <span class="status-badge status-${order.status}" style="margin-left: 8px;">${order.status}</span>
                        </div>
                        <span class="hm-order-date">${order.date}</span>
                    </div>
                    ${itemsHtml}
                    <div class="hm-order-total">
                        <span>Grand total</span>
                        <span class="hm-order-total-val">${currencySymbol}${parseFloat(order.total_price).toFixed(2)}</span>
                    </div>
                </div>
            `;
            });
        }

        document.getElementById('hm-body').innerHTML = html;
        document.getElementById('history-overlay').classList.add('active');
        document.getElementById('history-modal').classList.add('active');
    }

    function closeHistory() {
        document.getElementById('history-overlay').classList.remove('active');
        document.getElementById('history-modal').classList.remove('active');
    }
</script>
@endsection