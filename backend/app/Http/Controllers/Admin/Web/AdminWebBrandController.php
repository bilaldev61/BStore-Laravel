<?php

namespace App\Http\Controllers\Admin\Web;

use App\Http\Controllers\Admin\Web\Concerns\GeneratesSlugs;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreBrandRequest;
use App\Http\Requests\Admin\UpdateBrandRequest;
use App\Models\Brand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Brands screen of the Blade admin panel.
 *
 * The brand admin API was only ever reachable from the React panel that was removed, so
 * this brings the same capability back: search, product counts, logo, activation and a
 * delete that refuses a brand still holding products.
 *
 * Logos are written into public/brands rather than the public storage disk so they are
 * ordinary tracked files: they travel with the repository, survive a re-seed, and the
 * seeder can point at them by name. See storeLogo() and deleteLogo().
 */
class AdminWebBrandController extends Controller
{
    use GeneratesSlugs;

    public function index(Request $request): View
    {
        $search = $request->string('search')->trim()->value();

        $brands = Brand::query()
            ->withCount('products')
            ->when($request->string('visibility')->value() === 'hidden', fn($query) => $query->where('is_active', false))
            ->when($request->string('visibility')->value() === 'visible', fn($query) => $query->where('is_active', true))
            ->when($search !== '', fn($query) => $query->where('name', 'like', "%{$search}%"))
            ->orderBy('name')
            ->paginate(30)
            ->withQueryString();

        return view('admin.brands', [
            'brands' => $brands,
            'filters' => ['search' => $search, 'visibility' => $request->string('visibility')->value()],
            'totals' => [
                'count' => Brand::query()->count(),
                'inactive' => Brand::query()->where('is_active', false)->count(),
                'logoless' => Brand::query()->whereNull('logo_path')->count(),
            ],
        ]);
    }

    public function store(StoreBrandRequest $request): RedirectResponse
    {
        $payload = $request->validated();
        $payload['slug'] = ($payload['slug'] ?? '') !== '' ? $payload['slug'] : $this->uniqueSlug(Brand::class, $payload['name'], 'brand');

        if ($file = $request->file('logo')) {
            $payload['logo_path'] = $this->storeLogo($file, $payload['name']);
        }

        Brand::create($payload);

        return back()->with('status', "Brand “{$payload['name']}” was added.");
    }

    public function update(UpdateBrandRequest $request, Brand $brand): RedirectResponse
    {
        $payload = $request->validated();
        $name = $payload['name'] ?? $brand->name;
        $payload['slug'] = ($payload['slug'] ?? '') !== '' ? $payload['slug'] : $this->uniqueSlug(Brand::class, $name, 'brand', $brand);

        if ($file = $request->file('logo')) {
            $previous = $brand->logo_path;
            $payload['logo_path'] = $this->storeLogo($file, $name);

            // Only clean up the old file when it is genuinely a different file. Re-uploading
            // the same format for the same brand resolves to the same path, and deleting it
            // after the write would throw away the logo that was just saved.
            if ($previous !== null && $previous !== $payload['logo_path']) {
                $this->deleteLogo($previous);
            }
        }

        $brand->update($payload);

        return back()->with('status', "Brand “{$brand->name}” was saved.");
    }

    public function toggleActive(Brand $brand): RedirectResponse
    {
        $brand->update(['is_active' => ! $brand->is_active]);

        return back()->with('status', "“{$brand->name}” is now " . ($brand->is_active ? 'visible' : 'hidden') . '.');
    }

    public function destroy(Brand $brand): RedirectResponse
    {
        if ($brand->products()->exists()) {
            return back()->with('error', "“{$brand->name}” still has products, so it was kept.");
        }

        $name = $brand->name;

        if ($brand->logo_path !== null) {
            $this->deleteLogo($brand->logo_path);
        }

        $brand->delete();

        return back()->with('status', "Brand “{$name}” was deleted.");
    }

    /**
     * Write an uploaded logo next to the other demo media and return the root-relative
     * path product_image_url() serves from the public directory.
     *
     * The name is derived from the brand, never from the client filename, so it is stable,
     * collision-free against path traversal, and readable in git. The extension comes from
     * the guessed mime type, which the request rules already restrict to jpg/png/webp.
     */
    private function storeLogo(UploadedFile $file, string $name): string
    {
        $directory = public_path('brands');
        File::ensureDirectoryExists($directory);

        $filename = Str::slug($name) . '.' . $file->extension();
        $file->move($directory, $filename);

        return '/brands/' . $filename;
    }

    /**
     * Remove a logo, accepting both path shapes: /brands/x.webp for committed artwork and
     * a bare brands/x.png left behind by the earlier public-disk uploads.
     */
    private function deleteLogo(string $path): void
    {
        if (Str::startsWith($path, '/')) {
            File::delete(public_path(ltrim($path, '/')));

            return;
        }

        Storage::disk('public')->delete($path);
    }
}
