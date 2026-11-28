@extends('layouts.admin')

@section('title', 'Delivery')

@section('styles')
@include('admin.partials.list-styles')
<style>
    .status-picked_up,
    .status-in_transit {
        background: var(--admin-info-soft);
        color: var(--admin-info);
    }

    .code {
        font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
        font-size: 12px;
        color: var(--admin-fg-muted);
        background: var(--admin-surface-2);
        padding: 2px 8px;
        border-radius: 6px;
    }

    .courier-card {
        display: flex;
        gap: 10px;
        align-items: center;
        justify-content: space-between;
        background: var(--admin-bg);
        border: 1px solid var(--admin-line);
        border-radius: 14px;
        padding: 12px 16px;
        margin-bottom: 10px;
        font-size: 13px;
        box-shadow: 0 1px 2px rgba(15, 23, 42, .04);
        transition: box-shadow .15s ease, border-color .15s ease;
    }

    .courier-card:hover {
        border-color: #CBD5E1;
        box-shadow: 0 4px 14px rgba(15, 23, 42, .06);
    }

    .courier-card b {
        color: var(--admin-dark);
    }

    .couriers {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
        gap: 12px;
    }
</style>
@endsection

@section('content')
<div class="page-header">
    <div class="page-title">
        <h1>Delivery</h1>
        <p>Couriers and tracking codes on the shipments attached to each order's sub-order.</p>
    </div>
</div>

@include('admin.partials.flash')

<div class="stat-strip">
    <div class="stat-chip">
        <b>{{ number_format($totals['count']) }}</b>
        <span>Shipments</span>
    </div>
    <div class="stat-chip">
        <b>{{ number_format($totals['in_transit']) }}</b>
        <span>In transit</span>
    </div>
    <div class="stat-chip">
        <b>{{ number_format($totals['delivered']) }}</b>
        <span>Delivered</span>
    </div>
    <div class="stat-chip">
        <b>{{ number_format($totals['unassigned']) }}</b>
        <span>Waiting for a courier</span>
    </div>
</div>

@if ($unassigned->isNotEmpty())
<div class="form-card">
    <h3>Confirmed or shipped sub-orders with no courier yet</h3>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Sub-order</th>
                    <th>Parent order</th>
                    <th>State</th>
                    <th>Assign a courier</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($unassigned as $subOrder)
                <tr>
                    <td><span class="ref-tag">{{ $subOrder->sub_order_number }}</span></td>
                    <td class="muted">{{ $subOrder->order?->order_number }}</td>
                    <td><span class="status-badge status-{{ $subOrder->status }}">{{ $subOrder->status }}</span></td>
                    <td>
                        <form method="POST" action="{{ route('admin.shipments.store') }}" class="row-form">
                            @csrf
                            <input type="hidden" name="sub_order_id" value="{{ $subOrder->id }}">
                            <input class="inline-select" type="text" name="courier_name" placeholder="Courier" required
                                maxlength="255" style="min-width:130px;">
                            <input class="inline-select" type="text" name="tracking_code" placeholder="Tracking code"
                                maxlength="255" style="min-width:130px;">
                            <select class="inline-select" name="status" required>
                                @foreach ($statuses as $status)
                                <option value="{{ $status }}" @selected($status==='picked_up' )>
                                    {{ str_replace('_', ' ', $status) }}
                                </option>
                                @endforeach
                            </select>
                            <button type="submit" class="btn-primary-admin">Add</button>
                        </form>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

<div class="data-card">
    <form method="GET" action="{{ route('admin.delivery') }}" class="filter-bar">
        <div class="filter-field">
            <label for="search">Search</label>
            <input type="search" id="search" name="search" value="{{ $filters['search'] }}"
                placeholder="Tracking code, courier or sub-order">
        </div>
        <div class="filter-field">
            <label for="status">Status</label>
            <select id="status" name="status">
                <option value="">Any status</option>
                @foreach ($statuses as $status)
                <option value="{{ $status }}" @selected($filters['status']===$status )>
                    {{ str_replace('_', ' ', $status) }}
                </option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="btn-primary-admin">Filter</button>
        <a href="{{ route('admin.delivery') }}" class="btn-ghost-admin" style="text-decoration:none;">Reset</a>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Sub-order</th>
                    <th>Courier</th>
                    <th>Tracking</th>
                    <th>Status</th>
                    <th>Movement</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($shipments as $shipment)
                <tr>
                    <td>
                        <div class="strong">{{ $shipment->subOrder?->sub_order_number ?? '—' }}</div>
                        <div class="muted">{{ $shipment->subOrder?->order?->order_number }}</div>
                    </td>
                    <td>
                        <div class="strong">{{ $shipment->courier_name ?: 'Unassigned' }}</div>
                    </td>
                    <td>
                        @if ($shipment->tracking_code)
                        <span class="code">{{ $shipment->tracking_code }}</span>
                        @else
                        <span class="muted">no code</span>
                        @endif
                    </td>
                    <td>
                        <span class="status-badge status-{{ $shipment->status }}">{{ str_replace('_', ' ', $shipment->status) }}</span>
                    </td>
                    <td class="muted">
                        {{ $shipment->shipped_at ? 'shipped '.$shipment->shipped_at->format('j M Y') : 'not dispatched' }}
                        @if ($shipment->delivered_at)
                        <br>received {{ $shipment->delivered_at->format('j M Y') }}
                        @endif
                    </td>
                    <td>
                        {{-- One form per cell: a form may not straddle two table cells. --}}
                        <form method="POST" action="{{ route('admin.shipments.update', $shipment) }}" class="row-form">
                            @csrf
                            @method('PATCH')
                            <input class="inline-select" type="text" name="courier_name" required maxlength="255"
                                value="{{ $shipment->courier_name }}" placeholder="Courier" style="min-width:120px;">
                            <input class="inline-select" type="text" name="tracking_code" maxlength="255"
                                value="{{ $shipment->tracking_code }}" placeholder="Tracking code" style="min-width:120px;">
                            <select class="inline-select" name="status">
                                @foreach ($statuses as $status)
                                <option value="{{ $status }}" @selected($shipment->status===$status )>
                                    {{ str_replace('_', ' ', $status) }}
                                </option>
                                @endforeach
                            </select>
                            <button type="submit" class="btn-ok-admin">Save</button>
                        </form>
                        <form method="POST" action="{{ route('admin.shipments.destroy', $shipment) }}"
                            style="margin-top:8px;" onsubmit="return confirm('Remove this shipment record?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn-danger-admin">Remove</button>
                        </form>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" class="empty-cell">No shipment matches this filter.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @include('admin.partials.pager', ['items' => $shipments])
</div>

@if ($couriers->isNotEmpty())
<div class="form-card" style="margin-top:22px;">
    <h3>Courier load</h3>
    <div class="couriers">
        @foreach ($couriers as $courier)
        <div class="courier-card">
            <b>{{ $courier->courier_name }}</b>
            <span class="muted">
                {{ number_format($courier->shipments_count) }} shipment(s)
                @if ($courier->last_delivered)
                · last delivery {{ \Illuminate\Support\Carbon::parse($courier->last_delivered)->format('j M Y') }}
                @endif
            </span>
        </div>
        @endforeach
    </div>
</div>
@endif
@endsection