@extends('layouts.admin')

@section('title', 'Inventory')

@section('styles')
@include('admin.partials.list-styles')
<style>
    .inv-form {
        display: flex;
        gap: 8px;
        align-items: flex-end;
        flex-wrap: wrap;
    }

    .inv-cell {
        display: flex;
        flex-direction: column;
        gap: 3px;
    }

    .inv-cell label {
        font-size: 11px;
        text-transform: uppercase;
        letter-spacing: .04em;
        color: var(--admin-fg-muted);
    }

    .inv-cell input {
        width: 92px;
    }

    .stat-chip.is-active {
        border-color: var(--admin-primary);
        box-shadow: 0 6px 18px rgba(79, 70, 229, 0.14);
    }
</style>
@endsection

@section('content')
<div class="page-header">
    <div class="page-title">
        <h1>Inventory</h1>
        <p>Live price, stock and availability for every variant.</p>
    </div>
    @if (auth()->user()->hasPanelAccess())
    <a href="{{ route('admin.products.create') }}" class="btn-primary-admin" style="text-decoration:none;">Add product</a>
    @endif
</div>

@include('admin.partials.flash')

<div class="stat-strip">
    <a class="stat-chip {{ $filters['status'] === '' ? 'is-active' : '' }}" href="{{ route('admin.inventory') }}" style="text-decoration:none;color:inherit;cursor:pointer;"><b>{{ number_format($counts['rows']) }}</b><span>Stock rows</span></a>
    <a class="stat-chip {{ $filters['status'] === 'out' ? 'is-active' : '' }}" href="{{ route('admin.inventory', ['status' => 'out']) }}" style="text-decoration:none;color:inherit;cursor:pointer;"><b>{{ number_format($counts['out']) }}</b><span>Out of stock</span></a>
    <a class="stat-chip {{ $filters['status'] === 'unavailable' ? 'is-active' : '' }}" href="{{ route('admin.inventory', ['status' => 'unavailable']) }}" style="text-decoration:none;color:inherit;cursor:pointer;"><b>{{ number_format($counts['unavailable']) }}</b><span>Marked unavailable</span></a>
</div>

<div class="data-card">
    <form method="GET" action="{{ route('admin.inventory') }}" class="filter-bar">
        <div class="filter-field">
            <label for="search">Search product</label>
            <input type="search" id="search" name="search" value="{{ $filters['search'] }}" placeholder="Product name">
        </div>
        <div class="filter-field">
            <label for="status">Stock status</label>
            <select id="status" name="status">
                <option value="">All stock</option>
                <option value="out" @selected($filters['status']==='out' )>Out of stock</option>
                <option value="in" @selected($filters['status']==='in' )>In stock</option>
                <option value="unavailable" @selected($filters['status']==='unavailable' )>Marked unavailable</option>
                <option value="available" @selected($filters['status']==='available' )>Available</option>
            </select>
        </div>
        <button type="submit" class="btn-primary-admin">Filter</button>
        <a href="{{ route('admin.inventory') }}" class="btn-ghost-admin" style="text-decoration:none;">Reset</a>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Product &amp; variant</th>
                    <th>Status</th>
                    <th>Reserved</th>
                    <th>Price / stock / availability</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($inventories as $inventory)
                <tr>
                    <td>
                        <div class="strong">{{ $inventory->variant?->product?->name ?? 'Deleted product' }}</div>
                        <div class="muted">SKU {{ $inventory->variant?->sku ?? '-' }} &middot; barcode {{ $inventory->variant?->barcode ?? '-' }}</div>
                    </td>
                    <td>
                        @php $status = $inventory->variant?->product?->status; @endphp
                        @if ($status)
                        <span class="status-badge status-{{ $status->value }}">{{ ucfirst($status->value) }}</span>
                        @endif
                    </td>
                    <td>
                        <div class="money">{{ number_format($inventory->reserved_quantity) }}</div>
                        <div class="muted">held by carts</div>
                    </td>
                    <td>
                        <form method="POST" action="{{ route('admin.inventory.update', $inventory) }}" class="inv-form">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="lock_version" value="{{ $inventory->lock_version }}">
                            <div class="inv-cell">
                                <label for="price-{{ $inventory->id }}">Price</label>
                                <input type="number" id="price-{{ $inventory->id }}" name="price" min="0" step="0.01"
                                    value="{{ (float) $inventory->price }}">
                            </div>
                            <div class="inv-cell">
                                <label for="sale_price-{{ $inventory->id }}">Sale</label>
                                <input type="number" id="sale_price-{{ $inventory->id }}" name="sale_price" min="0" step="0.01"
                                    value="{{ $inventory->sale_price !== null ? (float) $inventory->sale_price : '' }}">
                            </div>
                            <div class="inv-cell">
                                <label for="quantity-{{ $inventory->id }}">Quantity</label>
                                <input type="number" id="quantity-{{ $inventory->id }}" name="quantity" min="0" step="1"
                                    value="{{ (int) $inventory->quantity }}">
                            </div>
                            <div class="inv-cell">
                                <label for="lead_time_days-{{ $inventory->id }}">Lead (d)</label>
                                <input type="number" id="lead_time_days-{{ $inventory->id }}" name="lead_time_days" min="0" max="365"
                                    value="{{ (int) $inventory->lead_time_days }}">
                            </div>
                            <div class="inv-cell">
                                <label>&nbsp;</label>
                                <label style="display:flex; align-items:center; gap:6px; font-size:12px; text-transform:none;">
                                    <input type="hidden" name="is_available" value="0">
                                    <input type="checkbox" name="is_available" value="1" @checked($inventory->is_available)>
                                    Available
                                </label>
                            </div>
                            <button type="submit" class="btn-primary-admin">Save</button>
                        </form>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="4" class="empty-cell">No stock rows yet. Add a product to create one.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @include('admin.partials.pager', ['items' => $inventories])
</div>
@endsection