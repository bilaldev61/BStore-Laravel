@extends('layouts.admin')

@section('title', 'Manage Categories')

@section('styles')
@include('admin.partials.list-styles')
@endsection

@section('content')
<div class="page-header">
    <div class="page-title">
        <h1>Categories</h1>
        <p>{{ number_format($totals['count']) }} categories, {{ number_format($totals['orphans']) }} at the top level.</p>
    </div>
</div>

@include('admin.partials.flash')

<div class="form-card">
    <h3>New category</h3>
    <form method="POST" action="{{ route('admin.categories.store') }}" class="form-grid" enctype="multipart/form-data">
        @csrf
        <div class="field">
            <label for="name">Name</label>
            <input type="text" id="name" name="name" required placeholder="Home & Kitchen">
        </div>
        <div class="field">
            <label for="slug">Slug (optional)</label>
            <input type="text" id="slug" name="slug" placeholder="derived from the name">
        </div>
        <div class="field">
            <label for="parent_id">Parent</label>
            <select id="parent_id" name="parent_id">
                <option value="">Top level</option>
                @foreach ($parents as $id => $name)
                <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
            </select>
        </div>
        <div class="field">
            <label for="sort_order">Sort order</label>
            <input type="number" id="sort_order" name="sort_order" min="0" value="0">
        </div>
        <div class="field">
            <label for="is_active">Visibility</label>
            <select id="is_active" name="is_active">
                <option value="1">Active</option>
                <option value="0">Hidden</option>
            </select>
        </div>
        <div class="field">
            <label for="image">Image (optional)</label>
            <input type="file" id="image" name="image" accept="image/*">
            <p class="form-hint">JPG, PNG or WEBP, up to 4 MB. Converted to WebP and saved into the repository at public/categories/&lt;slug&gt;.webp, so it survives a fresh clone.</p>
        </div>
        <div class="field-actions">
            <button type="submit" class="btn-primary-admin">Add category</button>
        </div>
    </form>
</div>

<div class="data-card">
    <form method="GET" action="{{ route('admin.categories') }}" class="filter-bar">
        <div class="filter-field">
            <label for="search">Search</label>
            <input type="search" id="search" name="search" value="{{ $filters['search'] }}" placeholder="Category name">
        </div>
        <button type="submit" class="btn-primary-admin">Filter</button>
        <a href="{{ route('admin.categories') }}" class="btn-ghost-admin" style="text-decoration:none;">Reset</a>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Category</th>
                    <th>Path</th>
                    <th>Products</th>
                    <th>Order</th>
                    <th>Visibility</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($categories as $category)
                <tr>
                    <td>
                        <div class="strong" style="padding-left: {{ $category->depth * 14 }}px;">{{ $category->name }}</div>
                        <div class="muted">/{{ $category->slug }}</div>
                    </td>
                    <td class="muted">{{ $category->parent?->name ?? 'Top level' }}</td>
                    <td>{{ number_format($category->products_count) }} products
                        @if ($category->children_count)
                        <div class="muted">{{ number_format($category->children_count) }} sub-categories</div>
                        @endif
                    </td>
                    <td>{{ $category->sort_order }}</td>
                    <td>
                        <form method="POST" action="{{ route('admin.categories.active', $category) }}">
                            @csrf
                            @method('PATCH')
                            <button type="submit" class="{{ $category->is_active ? 'btn-ok-admin' : 'btn-warn-admin' }}">
                                {{ $category->is_active ? 'Active' : 'Hidden' }}
                            </button>
                        </form>
                    </td>
                    <td>
                        <div style="display:flex; gap:8px; flex-wrap:wrap;">
                            <button type="button" class="btn-history" onclick="openCategory({{ $category->id }})">Edit</button>
                            <form method="POST" action="{{ route('admin.categories.destroy', $category) }}"
                                onsubmit="return confirm('Delete “{{ $category->name }}”? Categories with products are kept.');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn-danger-admin">Delete</button>
                            </form>
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" class="empty-cell">No category matches this filter.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @include('admin.partials.pager', ['items' => $categories])
</div>

<div class="drawer-overlay" id="drawer-overlay" onclick="closeCategory()"></div>
<div class="drawer" id="drawer">
    <div class="drawer-header">
        <h2 id="drawer-title">Category</h2>
        <button class="drawer-close" onclick="closeCategory()" aria-label="Close">&#10005;</button>
    </div>
    <div class="drawer-body">
        <form id="category-form" method="POST" class="field" style="gap:14px;" enctype="multipart/form-data">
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
                <label for="edit_parent_id">Parent</label>
                <select id="edit_parent_id" name="parent_id">
                    <option value="">Top level</option>
                    @foreach ($parents as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="edit_sort_order">Sort order</label>
                <input type="number" id="edit_sort_order" name="sort_order" min="0">
            </div>
            <div class="field">
                <label for="edit_is_active">Visibility</label>
                <select id="edit_is_active" name="is_active">
                    <option value="1">Active</option>
                    <option value="0">Hidden</option>
                </select>
            </div>
            <div class="field">
                <label>Image</label>
                <img id="edit_image_preview" alt="" style="max-width:140px; max-height:140px; border-radius:12px; object-fit:cover; border:1px solid var(--admin-line); display:none; margin-bottom:8px;">
                <input type="file" id="edit_image" name="image" accept="image/*">
                <p class="form-hint">Replaces the current tile. Saved into the repository at public/categories/&lt;slug&gt;.webp, named after this category.</p>
                <label id="edit_remove_wrap" style="display:none; align-items:center; gap:6px; margin-top:8px; font-weight:normal;">
                    <input type="checkbox" id="edit_remove_image" name="remove_image" value="1"> Remove current image
                </label>
            </div>
            <button type="submit" class="btn-primary-admin" style="width:fit-content;">Save category</button>
        </form>
    </div>
</div>

@php
$categoryRows = $categories->keyBy('id')->map(fn ($category) => [
'id' => $category->id,
'name' => $category->name,
'slug' => $category->slug,
'image' => $category->image,
'parent_id' => $category->parent_id,
'sort_order' => $category->sort_order,
'is_active' => $category->is_active,
])->all();
@endphp

<script>
    const categories = @json($categoryRows);

    function openCategory(id) {
        const category = categories[id];
        if (!category) return;

        document.getElementById('drawer-title').textContent = category.name;
        document.getElementById('edit_name').value = category.name;
        document.getElementById('edit_slug').value = category.slug ?? '';
        document.getElementById('edit_parent_id').value = category.parent_id ?? '';
        document.getElementById('edit_sort_order').value = category.sort_order ?? 0;
        document.getElementById('edit_is_active').value = category.is_active ? '1' : '0';
        document.getElementById('category-form').action = `/admin/categories/${id}`;

        const preview = document.getElementById('edit_image_preview');
        if (category.image) {
            preview.src = category.image;
            preview.style.display = 'block';
            document.getElementById('edit_remove_wrap').style.display = 'flex';
        } else {
            preview.removeAttribute('src');
            preview.style.display = 'none';
            document.getElementById('edit_remove_wrap').style.display = 'none';
        }
        document.getElementById('edit_image').value = '';
        document.getElementById('edit_remove_image').checked = false;

        document.getElementById('drawer-overlay').classList.add('active');
        document.getElementById('drawer').classList.add('active');
    }

    function closeCategory() {
        document.getElementById('drawer-overlay').classList.remove('active');
        document.getElementById('drawer').classList.remove('active');
    }
</script>
@endsection