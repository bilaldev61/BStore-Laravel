@extends('layouts.admin')

@section('title', 'Manage Brands')

@section('styles')
@include('admin.partials.list-styles')
@endsection

@section('content')
<div class="page-header">
    <div class="page-title">
        <h1>Brands</h1>
        <p>{{ number_format($totals['count']) }} brands. {{ number_format($totals['logoless']) }} still without a logo.</p>
    </div>
</div>

@include('admin.partials.flash')

<div class="form-card">
    <h3>New brand</h3>
    <form method="POST" action="{{ route('admin.brands.store') }}" class="form-grid" enctype="multipart/form-data">
        @csrf
        <div class="field">
            <label for="name">Name</label>
            <input type="text" id="name" name="name" required placeholder="Northline">
        </div>
        <div class="field">
            <label for="slug">Slug (optional)</label>
            <input type="text" id="slug" name="slug" placeholder="derived from the name">
        </div>
        <div class="field">
            <label for="logo">Logo (optional)</label>
            <input type="file" id="logo" name="logo" accept="image/*">
            <p class="form-hint">JPG, PNG or WEBP up to 2 MB. Square artwork around 512px on a transparent background fits the round brand tiles best.</p>
        </div>
        <div class="field">
            <label for="is_active">Visibility</label>
            <select id="is_active" name="is_active">
                <option value="1">Active</option>
                <option value="0">Hidden</option>
            </select>
        </div>
        <div class="field-actions">
            <button type="submit" class="btn-primary-admin">Add brand</button>
        </div>
    </form>
</div>

<div class="data-card">
    <form method="GET" action="{{ route('admin.brands') }}" class="filter-bar">
        <div class="filter-field">
            <label for="search">Search</label>
            <input type="search" id="search" name="search" value="{{ $filters['search'] }}" placeholder="Brand name">
        </div>
        <div class="filter-field">
            <label for="visibility">Visibility</label>
            <select id="visibility" name="visibility">
                <option value="">Active and hidden</option>
                <option value="visible" @selected($filters['visibility']==='visible' )>Active only</option>
                <option value="hidden" @selected($filters['visibility']==='hidden' )>Hidden only</option>
            </select>
        </div>
        <button type="submit" class="btn-primary-admin">Filter</button>
        <a href="{{ route('admin.brands') }}" class="btn-ghost-admin" style="text-decoration:none;">Reset</a>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Brand</th>
                    <th>Products</th>
                    <th>Visibility</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($brands as $brand)
                <tr>
                    <td>
                        <div style="display:flex; gap:12px; align-items:center;">
                            @php
                            $initial = mb_strtoupper(mb_substr(trim($brand->name), 0, 1));
                            $palette = ['#6366f1', '#8b5cf6', '#0ea5e9', '#14b8a6', '#22c55e', '#f59e0b', '#ef4444', '#ec4899', '#3b82f6', '#a855f7'];
                            $bg = $palette[abs((int) crc32($brand->name)) % count($palette)];
                            @endphp
                            {{-- The uploaded logo is the thing being checked here, so show it
                                 rather than the coloured initial. `contain` on a light ground
                                 because brand marks lose their outer ring when cropped.
                                 logo_path is never empty inside this branch, so the favicon
                                 fallback in product_image_url() cannot be reached. --}}
                            @if ($brand->logo_path)
                            <img class="thumb" src="{{ product_image_url($brand->logo_path) }}" alt="{{ $brand->name }} logo" style="object-fit:contain; padding:5px; background:#fff;">
                            @else
                            <span class="thumb" style="display:flex; align-items:center; justify-content:center; font-weight:800; font-size:18px; color:#fff; background:{{ $bg }}; box-shadow:0 4px 10px rgba(0,0,0,.12);">{{ $initial }}</span>
                            @endif
                            <div>
                                <div class="strong">{{ $brand->name }}</div>
                                <div class="muted">/{{ $brand->slug }}</div>
                            </div>
                        </div>
                    </td>
                    <td>{{ number_format($brand->products_count) }} products</td>
                    <td>
                        <form method="POST" action="{{ route('admin.brands.active', $brand) }}">
                            @csrf
                            @method('PATCH')
                            <button type="submit" class="{{ $brand->is_active ? 'btn-ok-admin' : 'btn-warn-admin' }}">
                                {{ $brand->is_active ? 'Active' : 'Hidden' }}
                            </button>
                        </form>
                    </td>
                    <td>
                        <div style="display:flex; gap:8px; flex-wrap:wrap;">
                            <button type="button" class="btn-history" onclick="openBrand({{ $brand->id }})">Edit</button>
                            <form method="POST" action="{{ route('admin.brands.destroy', $brand) }}"
                                onsubmit="return confirm('Delete “{{ $brand->name }}”? Brands with products are kept.');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn-danger-admin">Delete</button>
                            </form>
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="4" class="empty-cell">No brand matches this filter.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @include('admin.partials.pager', ['items' => $brands])
</div>

<div class="drawer-overlay" id="drawer-overlay" onclick="closeBrand()"></div>
<div class="drawer" id="drawer">
    <div class="drawer-header">
        <h2 id="drawer-title">Brand</h2>
        <button class="drawer-close" onclick="closeBrand()" aria-label="Close">&#10005;</button>
    </div>
    <div class="drawer-body">
        <form id="brand-form" method="POST" class="field" style="gap:14px;" enctype="multipart/form-data">
            @csrf
            @method('PATCH')
            <div class="field">
                <label for="edit_name">Name</label>
                <input type="text" id="edit_name" name="name" required>
            </div>
            <div class="field">
                <label for="edit_slug">Slug</label>
                <input type="text" id="edit_slug" name="slug">
            </div>
            <div class="field">
                <label for="edit_logo">Replace logo (optional)</label>
                <input type="file" id="edit_logo" name="logo" accept="image/*">
                <p class="form-hint">JPG, PNG or WEBP up to 2 MB. Saved in the repository as brands/{{ Str::slug($brand->name) }} plus the extension of the file you pick, replacing the previous logo.</p>
            </div>
            <div class="field">
                <label for="edit_is_active">Visibility</label>
                <select id="edit_is_active" name="is_active">
                    <option value="1">Active</option>
                    <option value="0">Hidden</option>
                </select>
            </div>
            <button type="submit" class="btn-primary-admin" style="width:fit-content;">Save brand</button>
        </form>
    </div>
</div>

{{-- Built outside the script tag: the editor's HTML formatter rewrites `->` inside
     script blocks, which would break the Blade expression below. --}}
@php
$brandRows = $brands->keyBy('id')->map(fn ($brand) => [
'id' => $brand->id,
'name' => $brand->name,
'slug' => $brand->slug,
'is_active' => $brand->is_active,
])->all();
@endphp

<script>
    const brands = @json($brandRows);

    function openBrand(id) {
        const brand = brands[id];
        if (!brand) return;

        document.getElementById('drawer-title').textContent = brand.name;
        document.getElementById('edit_name').value = brand.name;
        document.getElementById('edit_slug').value = brand.slug ?? '';
        document.getElementById('edit_is_active').value = brand.is_active ? '1' : '0';
        document.getElementById('brand-form').action = `/admin/brands/${id}`;

        document.getElementById('drawer-overlay').classList.add('active');
        document.getElementById('drawer').classList.add('active');
    }

    function closeBrand() {
        document.getElementById('drawer-overlay').classList.remove('active');
        document.getElementById('drawer').classList.remove('active');
    }
</script>
@endsection