<?php

namespace App\Http\Controllers\Admin\Web;

use App\Http\Controllers\Admin\Web\Concerns\GeneratesSlugs;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreCategoryRequest;
use App\Http\Requests\Admin\UpdateCategoryRequest;
use App\Models\Category;
use App\Support\CommittedImage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Categories screen of the Blade admin panel.
 *
 * Same rules as the category admin API: the tree is ordered by depth and sort order, a
 * category holding products or children is refused on delete, and a blank slug is
 * derived from the name.
 *
 * Images are written to public/categories/<slug>.webp rather than to the gitignored
 * public storage disk, so artwork uploaded here is a tracked file that travels with the
 * repository. Database\Seeders\Concerns\SeedsDemoImages relinks those files by slug after
 * a re-seed, which is how an uploaded tile survives a fresh clone. See storeCategoryImage().
 */
class AdminWebCategoryController extends Controller
{
    use GeneratesSlugs;

    public function index(Request $request): View
    {
        $search = $request->string('search')->trim()->value();

        $categories = Category::query()
            ->with('parent:id,name')
            ->withCount(['products', 'children'])
            ->when($search !== '', fn($query) => $query->where('name', 'like', "%{$search}%"))
            ->orderBy('depth')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate(30)
            ->withQueryString();

        return view('admin.categories', [
            'categories' => $categories,
            'parents' => Category::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'filters' => ['search' => $search],
            'totals' => [
                'count' => Category::query()->count(),
                'inactive' => Category::query()->where('is_active', false)->count(),
                'orphans' => Category::query()->whereNull('parent_id')->count(),
            ],
        ]);
    }

    public function store(StoreCategoryRequest $request): RedirectResponse
    {
        $payload = $request->validated();
        $payload['slug'] = ($payload['slug'] ?? '') !== '' ? $payload['slug'] : $this->uniqueSlug(Category::class, $payload['name'], 'category');

        if ($request->hasFile('image')) {
            $payload['image'] = $this->storeCategoryImage($request->file('image'), $payload['slug']);
        } else {
            unset($payload['image']);
        }

        Category::create($payload);

        return back()->with('status', "Category “{$payload['name']}” was added.");
    }

    public function update(UpdateCategoryRequest $request, Category $category): RedirectResponse
    {
        $payload = $request->validated();
        $name = $payload['name'] ?? $category->name;
        $payload['slug'] = ($payload['slug'] ?? '') !== '' ? $payload['slug'] : $this->uniqueSlug(Category::class, $name, 'category', $category);

        $previousImage = $category->image;
        $replaceImage = $request->hasFile('image');
        $removeImage = $request->boolean('remove_image');

        if ($replaceImage) {
            $payload['image'] = $this->storeCategoryImage($request->file('image'), $payload['slug']);
        } elseif ($removeImage) {
            $payload['image'] = null;
        } else {
            unset($payload['image']);
        }

        $category->update($payload);

        // Only drop the old file once the new state is persisted, and only when it is
        // genuinely a different file: the name comes from the slug, so re-uploading an
        // image for the same category resolves to the path that was just written.
        if (($replaceImage || $removeImage) && $previousImage && $previousImage !== ($payload['image'] ?? null)) {
            $this->deleteCategoryImage($previousImage);
        }

        return back()->with('status', "Category “{$category->name}” was saved.");
    }

    /**
     * Write the upload to public/categories/<slug>.webp and return its root-relative
     * path, which is the shape product_image_url() serves from the public directory.
     *
     * The name is derived from the slug, never from the client filename, so replacing a
     * tile reuses the same tracked file and the seeder can find it again by name.
     */
    private function storeCategoryImage(UploadedFile $file, string $slug): ?string
    {
        return CommittedImage::write($file, 'categories', $slug);
    }

    /**
     * Delete a stored category image.
     *
     * Accepts every shape the column has held: /categories/x.webp for committed panel
     * artwork, an absolute URL or a bare categories/x.png from the earlier public-disk
     * uploads. Anything else (a frontend path a clone depends on) is left alone.
     */
    private function deleteCategoryImage(string $path): void
    {
        if (Str::startsWith($path, '/categories/')) {
            CommittedImage::delete($path);

            return;
        }

        if (Str::startsWith($path, '/')) {
            return;
        }

        $disk = Storage::disk('public');
        $prefix = rtrim($disk->url(''), '/') . '/';
        $relative = Str::startsWith($path, $prefix) ? Str::after($path, $prefix) : $path;

        if ($disk->exists($relative)) {
            $disk->delete($relative);
        }
    }

    public function toggleActive(Category $category): RedirectResponse
    {
        $category->update(['is_active' => ! $category->is_active]);

        return back()->with('status', "“{$category->name}” is now " . ($category->is_active ? 'visible' : 'hidden') . '.');
    }

    public function destroy(Category $category): RedirectResponse
    {
        if ($category->products()->exists() || $category->children()->exists()) {
            return back()->with('error', "“{$category->name}” still has products or sub-categories, so it was kept.");
        }

        $name = $category->name;

        if ($category->image !== null) {
            $this->deleteCategoryImage($category->image);
        }

        $category->delete();

        return back()->with('status', "Category “{$name}” was deleted.");
    }
}
