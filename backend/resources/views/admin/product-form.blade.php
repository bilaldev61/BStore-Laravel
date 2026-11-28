@extends('layouts.admin')

@section('title', $product ? 'Edit Product' : 'Add Product')

@section('styles')
@include('admin.partials.list-styles')
<style>
    .gallery {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
        gap: 14px;
        margin: 8px 0 4px;
    }

    .gallery-card {
        border: 1px solid var(--admin-border);
        border-radius: 12px;
        padding: 8px;
        background: var(--admin-surface-2, rgba(0, 0, 0, 0.02));
        display: flex;
        flex-direction: column;
        gap: 8px;
    }

    .gallery-card img {
        width: 100%;
        height: 110px;
        object-fit: cover;
        border-radius: 8px;
    }

    .gallery-card label {
        display: flex;
        align-items: center;
        gap: 6px;
        font-size: 12px;
        color: var(--admin-fg-muted);
    }

    .gallery-empty {
        font-size: 13px;
        color: var(--admin-fg-muted);
        margin: 4px 0 0;
    }
</style>
@endsection

@section('content')
<div class="page-header">
    <div class="page-title">
        <h1>{{ $product ? 'Edit product' : 'Add a product' }}</h1>
        <p>{{ $product ? 'Update the listing details. Price and stock live on the Inventory screen.' : 'Create a listing with its first variant, price and starting stock.' }}</p>
    </div>
    <a href="{{ route('admin.products') }}" class="btn-ghost-admin" style="text-decoration:none;">Back to products</a>
</div>

@include('admin.partials.flash')

<form method="POST" class="form-card form-grid" enctype="multipart/form-data"
    action="{{ $product ? route('admin.products.update', $product) : route('admin.products.store') }}">
    @csrf
    @if ($product)
    @method('PATCH')
    @endif

    {{-- Reusable header fields --}}
    <div class="field">
        <label for="name">Name *</label>
        <input type="text" id="name" name="name" required maxlength="255"
            value="{{ old('name', $product?->name) }}">
    </div>
    <div class="field">
        <label for="category_id">Category *</label>
        <select id="category_id" name="category_id" required>
            <option value="">Select a category</option>
            @foreach ($categories as $id => $name)
            <option value="{{ $id }}" @selected((int) old('category_id', $product?->category_id) === $id)>{{ $name }}</option>
            @endforeach
        </select>
    </div>
    <div class="field">
        <label for="brand_id">Brand</label>
        <select id="brand_id" name="brand_id">
            <option value="">No brand</option>
            @foreach ($brands as $id => $name)
            <option value="{{ $id }}" @selected((int) old('brand_id', $product?->brand_id) === $id)>{{ $name }}</option>
            @endforeach
        </select>
    </div>
    <div class="field" style="grid-column:1 / -1;">
        <label for="description">Description</label>
        <textarea id="description" name="description" style="min-height:140px;">{{ old('description', $product?->description) }}</textarea>
    </div>

    @if ($product)
    <div class="field">
        <label for="meta_title">Meta title</label>
        <input type="text" id="meta_title" name="meta_title" maxlength="255" value="{{ old('meta_title', $product->meta_title) }}">
    </div>
    <div class="field">
        <label for="meta_description">Meta description</label>
        <input type="text" id="meta_description" name="meta_description" maxlength="500" value="{{ old('meta_description', $product->meta_description) }}">
    </div>
    <label style="display:flex; align-items:center; gap:8px; font-size:13px; color: var(--admin-fg-muted); grid-column:1 / -1;">
        <input type="hidden" name="is_active" value="0">
        <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $product->is_active))>
        Visible in the catalogue
    </label>
    <p class="form-hint" style="grid-column:1 / -1;">To publish, reject or change the moderation status, use the Status control in the Products list.</p>
    <div class="field-actions">
        <button type="submit" class="btn-primary-admin">Save changes</button>
    </div>
    @else
    {{-- Create-only: moderation status --}}
    <div class="field">
        <label for="status">Status</label>
        <select id="status" name="status" required>
            @foreach ($statuses as $status)
            <option value="{{ $status->value }}" @selected(old('status', $defaultStatus->value) === $status->value)>{{ ucfirst($status->value) }}</option>
            @endforeach
        </select>
        <p class="form-hint">Approved listings are visible right away; other statuses stay hidden until you publish them.</p>
    </div>

    {{-- Create-only: first variant, price and stock --}}
    <div class="field">
        <label for="price">Price *</label>
        <input type="number" id="price" name="price" min="0" step="0.01" required value="{{ old('price') }}">
    </div>
    <div class="field">
        <label for="sale_price">Sale price</label>
        <input type="number" id="sale_price" name="sale_price" min="0" step="0.01" value="{{ old('sale_price') }}">
    </div>
    <div class="field">
        <label for="quantity">Starting stock</label>
        <input type="number" id="quantity" name="quantity" min="0" step="1" value="{{ old('quantity', 0) }}">
    </div>
    <div class="field">
        <label for="lead_time_days">Lead time (days)</label>
        <input type="number" id="lead_time_days" name="lead_time_days" min="0" max="365" value="{{ old('lead_time_days', 0) }}">
    </div>
    <div class="field">
        <label for="sku">Product code (SKU)</label>
        <input type="text" id="sku" name="sku" maxlength="64" value="{{ old('sku') }}" placeholder="auto-generated if blank">
    </div>
    <div class="field">
        <label for="weight_grams">Weight (grams)</label>
        <input type="number" id="weight_grams" name="weight_grams" min="0" step="1" value="{{ old('weight_grams') }}">
    </div>
    <label style="display:flex; align-items:center; gap:8px; font-size:13px; color: var(--admin-fg-muted); grid-column:1 / -1;">
        <input type="hidden" name="is_available" value="0">
        <input type="checkbox" name="is_available" value="1" @checked(old('is_available', '1' )==='1' )>
        Available for purchase
    </label>
    <div class="field" style="grid-column:1 / -1;">
        <label for="images">Product images</label>
        <input type="file" id="images" name="images[]" accept="image/*" multiple>
        <p class="form-hint">JPG, PNG or WEBP, up to 4 MB each. The first image becomes the cover. Uploads are converted to WebP and saved into the repository at public/products, so they are still there after a fresh clone. Transparent backgrounds look best.</p>
    </div>
    <div class="field-actions">
        <button type="submit" class="btn-primary-admin">Create product</button>
    </div>
    @endif
</form>

@if ($product)
<form method="POST" class="form-card form-grid" enctype="multipart/form-data" style="margin-top:16px;"
    action="{{ route('admin.products.media', $product) }}">
    @csrf

    <div class="field" style="grid-column:1 / -1;">
        <label>Current images</label>
        @if ($product->images->isEmpty())
        <p class="gallery-empty">No images yet. Add one below to give this listing a cover.</p>
        @else
        <div class="gallery">
            @foreach ($product->images as $image)
            <div class="gallery-card">
                <img src="{{ product_image_url($image->path) }}" alt="{{ $image->alt ?? $product->name }}">
                <label>
                    <input type="radio" name="primary_image_id" value="{{ $image->id }}" @checked($image->is_primary)>
                    Cover image
                </label>
                <label>
                    <input type="checkbox" name="remove_images[]" value="{{ $image->id }}">
                    Remove
                </label>
            </div>
            @endforeach
        </div>
        @endif
    </div>

    <div class="field" style="grid-column:1 / -1;">
        <label for="add_images">Add images</label>
        <input type="file" id="add_images" name="images[]" accept="image/*" multiple>
        <p class="form-hint">JPG, PNG or WEBP, up to 4 MB each. Pick one tile as the cover, or tick “Remove” to drop it. Uploads are converted to WebP and saved into the repository at public/products, so they survive a fresh clone; a tile whose picture is still missing is filled in under the name it already has. Transparent backgrounds look best.</p>
    </div>

    <div class="field-actions">
        <button type="submit" class="btn-primary-admin">Save images</button>
    </div>
</form>
@endif
@endsection