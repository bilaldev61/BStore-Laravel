@extends('layouts.admin')

@section('title', 'Returns & Refunds')

@section('styles')
@include('admin.partials.list-styles')
<style>
    .status-processed {
        background: var(--admin-success-soft);
        color: var(--admin-success);
    }

    .reason-cell {
        max-width: 340px;
        font-size: 13px;
        color: var(--admin-fg-muted);
        line-height: 1.5;
    }
</style>
@endsection

@section('content')
<div class="page-header">
    <div class="page-title">
        <h1>Returns &amp; Refunds</h1>
        <p>Money handed back to a buyer, and the payment state that follows it.</p>
    </div>
</div>

@include('admin.partials.flash')

<div class="stat-strip">
    <div class="stat-chip">
        <b>{{ number_format($totals['count']) }}</b>
        <span>Requests</span>
    </div>
    <div class="stat-chip">
        <b>{{ number_format($totals['pending']) }}</b>
        <span>Awaiting a decision</span>
    </div>
    <div class="stat-chip">
        <b>{{ format_price($totals['pending_value']) }}</b>
        <span>Held value</span>
    </div>
    <div class="stat-chip">
        <b>{{ format_price($totals['processed_value']) }}</b>
        <span>Already refunded</span>
    </div>
</div>

@if ($refundable->isNotEmpty())
<div class="form-card">
    <h3>Raise a refund</h3>
    <p class="muted" style="margin-bottom:14px;">
        Only a sub-order whose parent order is fully paid and has no open refund is listed.
    </p>
    <form method="POST" action="{{ route('admin.returns.store') }}" class="form-grid">
        @csrf
        <div class="field">
            <label for="sub_order_id">Sub-order</label>
            <select id="sub_order_id" name="sub_order_id" required>
                @foreach ($refundable as $subOrder)
                <option value="{{ $subOrder->id }}">
                    {{ $subOrder->sub_order_number }} · {{ $subOrder->order?->order_number }} · {{ format_price($subOrder->order?->grand_total) }}
                </option>
                @endforeach
            </select>
        </div>
        <div class="field">
            <label for="amount">Amount</label>
            <input type="number" id="amount" name="amount" step="0.01" min="0.01" required placeholder="0.00">
        </div>
        <div class="field">
            <label for="reason">Reason</label>
            <input type="text" id="reason" name="reason" maxlength="1000" required
                placeholder="Damaged on arrival, buyer changed size">
        </div>
        <div class="field-actions">
            <button type="submit" class="btn-primary-admin">Create refund</button>
        </div>
    </form>
</div>
@endif

<div class="data-card">
    <form method="GET" action="{{ route('admin.returns') }}" class="filter-bar">
        <div class="filter-field">
            <label for="search">Search</label>
            <input type="search" id="search" name="search" value="{{ $filters['search'] }}"
                placeholder="Reason, gateway reference or sub-order">
        </div>
        <div class="filter-field">
            <label for="status">Status</label>
            <select id="status" name="status">
                <option value="">Any status</option>
                @foreach ($statuses as $status)
                <option value="{{ $status }}" @selected($filters['status']===$status )>{{ $status }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="btn-primary-admin">Filter</button>
        <a href="{{ route('admin.returns') }}" class="btn-ghost-admin" style="text-decoration:none;">Reset</a>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Sub-order</th>
                    <th>Requested by</th>
                    <th>Amount</th>
                    <th>Reason</th>
                    <th>Status</th>
                    <th>Decision</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($refunds as $refund)
                <tr>
                    <td>
                        <div class="strong">{{ $refund->subOrder?->sub_order_number ?? '—' }}</div>
                        @if ($refund->gateway_reference)
                        <div class="muted">ref {{ $refund->gateway_reference }}</div>
                        @endif
                    </td>
                    <td>
                        <div>{{ $refund->requestedBy?->name ?? 'System' }}</div>
                        <div class="muted">{{ $refund->created_at->format('j M Y') }}</div>
                    </td>
                    <td class="money">{{ format_price($refund->amount) }}</td>
                    <td class="reason-cell">{{ $refund->reason }}</td>
                    <td><span class="status-badge status-{{ $refund->status }}">{{ $refund->status }}</span></td>
                    <td>
                        @if ($refund->status === 'pending')
                        <div style="display:flex; gap:8px; flex-wrap:wrap;">
                            <form method="POST" action="{{ route('admin.returns.process', $refund) }}"
                                onsubmit="return confirm('Mark {{ format_price($refund->amount) }} as returned to the buyer?');">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="decision" value="processed">
                                <button type="submit" class="btn-ok-admin">Process</button>
                            </form>
                            <form method="POST" action="{{ route('admin.returns.process', $refund) }}">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="decision" value="rejected">
                                <button type="submit" class="btn-danger-admin">Reject</button>
                            </form>
                        </div>
                        @else
                        <div class="muted">
                            {{ $refund->processed_at ? 'done '.$refund->processed_at->format('j M Y') : 'closed' }}
                        </div>
                        @endif
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" class="empty-cell">No refund matches this filter.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @include('admin.partials.pager', ['items' => $refunds])
</div>
@endsection