@extends('layouts.admin')

@section('title', 'Manage Products')

@section('styles')
@include('admin.partials.list-styles')
@endsection

@section('content')
<div class="page-header">
    <div class="page-title">
        <h1>Products</h1>
        <p>{{ number_format($counts['total']) }} catalogue entries. Items awaiting review appear in the pending queue.</p>
    </div>
    <a href="{{ route('admin.products.create') }}" class="btn-primary-admin" style="text-decoration:none;">Add product</a>
</div>

@include('admin.partials.flash')

<div class="stat-strip">
    <div class="stat-chip"><b>{{ number_format($counts['pending']) }}</b><span>Pending</span></div>
    <div class="stat-chip"><b>{{ number_format($counts['approved']) }}</b><span>Approved</span></div>
    <div class="stat-chip"><b>{{ number_format($counts['rejected']) }}</b><span>Rejected</span></div>
    <div class="stat-chip"><b>{{ number_format($counts['draft']) }}</b><span>Draft</span></div>
</div>

<div class="data-card">
    <form method="GET" action="{{ route('admin.products') }}" class="filter-bar">
        <div class="filter-field">
            <label for="search">Search</label>
            <input type="search" id="search" name="search" value="{{ $filters['search'] }}" placeholder="Name, slug or text">
        </div>
        <div class="filter-field">
            <label for="status">Status</label>
            <select id="status" name="status">
                <option value="">All statuses</option>
                @foreach ($statuses as $status)
                <option value="{{ $status->value }}" @selected($filters['status']===$status->value)>{{ ucfirst($status->value) }}</option>
                @endforeach
            </select>
        </div>
        <div class="filter-field">
            <label for="category">Category</label>
            <select id="category" name="category">
                <option value="">All categories</option>
                @foreach ($categories as $id => $name)
                <option value="{{ $id }}" @selected((string) $filters['category']===(string) $id)>{{ $name }}</option>
                @endforeach
            </select>
        </div>
        <div class="filter-field">
            <label for="visibility">Visibility</label>
            <select id="visibility" name="visibility">
                <option value="">Visible and hidden</option>
                <option value="visible" @selected($filters['visibility']==='visible' )>Visible only</option>
                <option value="hidden" @selected($filters['visibility']==='hidden' )>Hidden only</option>
            </select>
        </div>
        <button type="submit" class="btn-primary-admin">Filter</button>
        <a href="{{ route('admin.products') }}" class="btn-ghost-admin" style="text-decoration:none;">Reset</a>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Product</th>
                    <th>Category &amp; brand</th>
                    <th>Price &amp; stock</th>
                    <th>Moderation</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($products as $product)
                <tr>
                    <td>
                        <div style="display:flex; gap:12px; align-items:center;">
                            @php $image = $product->images->first(); @endphp
                            <img class="thumb" src="{{ product_image_url($image?->path) }}" alt="">
                            <div>
                                <div class="strong">{{ $product->name }}</div>
                                <div class="muted">/{{ $product->slug }}</div>
                            </div>
                        </div>
                    </td>
                    <td>
                        <div class="muted">{{ $product->category?->name ?? 'Uncategorised' }}
                            &middot; {{ $product->brand?->name ?? 'No brand' }}</div>
                    </td>
                    <td>
                        @php $prices = $product->variants->flatMap(fn ($variant) => $variant->inventories->map(fn ($inventory) => (float) ($inventory->sale_price ?: $inventory->price))); @endphp
                        @php $stock = $product->variants->flatMap(fn ($variant) => $variant->inventories)->sum('quantity'); @endphp
                        <div class="money">
                            {{ $prices->isNotEmpty() ? currency_symbol() . number_format($prices->min(), 2) . ($prices->max() > $prices->min() ? ' – ' . number_format($prices->max(), 2) : '') : 'No price' }}
                        </div>
                        <div class="muted">{{ number_format($stock) }} in stock &middot; {{ $product->variants_count }} variants</div>
                    </td>
                    <td>
                        <form method="POST" action="{{ route('admin.products.status', $product) }}" class="row-form">
                            @csrf
                            @method('PATCH')
                            <select name="status" class="inline-select" aria-label="Status for {{ $product->name }}">
                                @foreach ($statuses as $status)
                                <option value="{{ $status->value }}" @selected($product->status === $status)>{{ ucfirst($status->value) }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="btn-history">Apply</button>
                        </form>
                        <div style="margin-top:6px;">
                            <span class="status-badge status-{{ $product->status->value }}">{{ ucfirst($product->status->value) }}</span>
                            <span class="status-badge {{ $product->is_active ? 'status-active' : 'status-inactive' }}">{{ $product->is_active ? 'Visible' : 'Hidden' }}</span>
                        </div>
                    </td>
                    <td>
                        <div style="display:flex; gap:8px; flex-wrap:wrap;">
                            <form method="POST" action="{{ route('admin.products.visibility', $product) }}">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="btn-history">{{ $product->is_active ? 'Hide' : 'Show' }}</button>
                            </form>
                            <button type="button" class="btn-history" onclick="openProduct({{ $product->id }})">Edit</button>
                            <a href="{{ route('admin.products.edit', $product) }}" class="btn-history" style="text-decoration:none;">Details &amp; images</a>
                            <form method="POST" action="{{ route('admin.products.destroy', $product) }}"
                                onsubmit="return confirm('Archive “{{ $product->name }}”?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn-danger-admin">Archive</button>
                            </form>
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="5" class="empty-cell">No product matches this filter.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @include('admin.partials.pager', ['items' => $products])
</div>

<div class="drawer-overlay" id="drawer-overlay" onclick="closeProduct()"></div>
<div class="drawer" id="drawer">
    <div class="drawer-header">
        <h2 id="drawer-title">Product details</h2>
        <button class="drawer-close" onclick="closeProduct()" aria-label="Close">&#10005;</button>
    </div>
    <div class="drawer-body">
        <form id="product-form" method="POST" class="field" style="gap:14px;">
            @csrf
            @method('PATCH')
            <div class="field">
                <label for="name">Name</label>
                <input type="text" id="name" name="name" required>
            </div>
            <div class="field">
                <label for="category_id">Category</label>
                <select id="category_id" name="category_id">
                    @foreach ($categories as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="meta_title">Meta title</label>
                <input type="text" id="meta_title" name="meta_title" maxlength="255">
            </div>
            <div class="field">
                <label for="meta_description">Meta description</label>
                <textarea id="meta_description" name="meta_description" maxlength="500"></textarea>
            </div>
            <div class="field">
                <label for="description">Description</label>
                <textarea id="description" name="description" style="min-height:140px;"></textarea>
            </div>
            <label style="display:flex; align-items:center; gap:8px; font-size:13px; color: var(--admin-fg-muted);">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" id="is_active" name="is_active" value="1">
                Visible in the catalogue
            </label>
            <button type="submit" class="btn-primary-admin" style="width:fit-content;">Save product</button>
        </form>
    </div>
</div>

@php
$productRows = $products->keyBy('id')->map(fn ($product) => [
'id' => $product->id,
'name' => $product->name,
'category_id' => $product->category_id,
'meta_title' => $product->meta_title,
'meta_description' => $product->meta_description,
'description' => $product->description,
'is_active' => $product->is_active,
])->all();
@endphp

<script>
    const products = @json($productRows);

    function openProduct(id) {
        const product = products[id];
        if (!product) return;

        document.getElementById('drawer-title').textContent = product.name;
        document.getElementById('name').value = product.name;
        document.getElementById('category_id').value = product.category_id ?? '';
        document.getElementById('meta_title').value = product.meta_title ?? '';
        document.getElementById('meta_description').value = product.meta_description ?? '';
        document.getElementById('description').value = product.description ?? '';
        document.getElementById('is_active').checked = Boolean(product.is_active);
        document.getElementById('product-form').action = `/admin/products/${id}`;

        document.getElementById('drawer-overlay').classList.add('active');
        document.getElementById('drawer').classList.add('active');
    }

    function closeProduct() {
        document.getElementById('drawer-overlay').classList.remove('active');
        document.getElementById('drawer').classList.remove('active');
    }
</script>
@endsection