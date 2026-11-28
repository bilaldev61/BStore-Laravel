<?php

namespace App\Http\Controllers\Admin\Web;

use App\Enums\ProductStatus;
use App\Http\Controllers\Admin\Web\Concerns\ResolvesOperationsStore;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreAdminProductRequest;
use App\Http\Requests\Admin\UpdateAdminProductMediaRequest;
use App\Http\Requests\Admin\UpdateProductRequest;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Services\VendorCatalogService;
use App\Support\CommittedImage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Products screen of the Blade admin panel.
 *
 * Status / category / search filters plus moderation and metadata editing, and
 * opens a row drawer with the variants and live prices.
 */
class AdminWebProductController extends Controller
{
    use ResolvesOperationsStore;

    public function __construct(private readonly VendorCatalogService $catalog) {}

    /**
     * The "add a product" form: header fields plus the first variant's price and stock.
     */
    public function create(): View
    {
        return view('admin.product-form', [
            'product' => null,
            'statuses' => ProductStatus::cases(),
            'categories' => Category::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'brands' => Brand::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'defaultStatus' => ProductStatus::Approved,
        ]);
    }

    public function store(StoreAdminProductRequest $request): RedirectResponse
    {
        $product = $this->catalog->create($this->operationsStore(), $request->payload());

        $this->attachUploadedImages($product, array_values(array_filter((array) $request->file('images', []))));

        return redirect()->route('admin.products')
            ->with('status', "“{$product->name}” was added to the catalogue.");
    }

    /**
     * Full-page header editor. Price and stock are managed on the Inventory screen.
     */
    public function edit(Product $product): View
    {
        $product->load(['images' => fn($query) => $query->orderBy('sort_order')->orderBy('id')]);

        return view('admin.product-form', [
            'product' => $product,
            'statuses' => ProductStatus::cases(),
            'categories' => Category::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'brands' => Brand::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'defaultStatus' => $product->status,
        ]);
    }

    /**
     * Save the image gallery: remove ticked rows, store new uploads, set the primary.
     */
    public function updateMedia(UpdateAdminProductMediaRequest $request, Product $product): RedirectResponse
    {
        $removed = 0;

        foreach ($request->removeImageIds() as $imageId) {
            $image = $product->images()->whereKey($imageId)->first();

            if ($image !== null) {
                $this->deleteProductImage($image);
                $removed++;
            }
        }

        $added = $this->attachUploadedImages($product, $request->uploadedFiles());

        $coverChanged = false;

        if ($primaryId = $request->integer('primary_image_id')) {
            $coverChanged = ! $product->images()->whereKey($primaryId)->value('is_primary');

            $product->images()->whereKey($primaryId)->update(['is_primary' => true]);
            $product->images()->whereKeyNot($primaryId)->update(['is_primary' => false]);
        }

        // Exactly one image must be primary so the storefront always has a cover.
        if (! $product->images()->where('is_primary', true)->exists()) {
            $product->images()->orderBy('sort_order')->orderBy('id')->first()?->update(['is_primary' => true]);
        }

        return back()->with('status', $this->mediaFlashMessage($product, $added, $removed, $coverChanged));
    }

    /**
     * Describe what the save actually did.
     *
     * "Images were updated" reads the same whether the operator added four photos or
     * pressed the button with an empty form, which is no confirmation at all.
     */
    private function mediaFlashMessage(Product $product, int $added, int $removed, bool $coverChanged): string
    {
        $changes = [];

        if ($added > 0) {
            $changes[] = $added === 1 ? '1 image added' : "{$added} images added";
        }

        if ($removed > 0) {
            $changes[] = $removed === 1 ? '1 removed' : "{$removed} removed";
        }

        if ($coverChanged) {
            $changes[] = 'cover image changed';
        }

        if ($changes === []) {
            return "No image changes were saved for “{$product->name}”.";
        }

        return "Images for “{$product->name}” were updated: " . implode(', ', $changes) . '.';
    }

    public function index(Request $request): View
    {
        $search = $request->string('search')->trim()->value();

        $products = Product::query()
            ->with(['category:id,name', 'brand:id,name', 'images' => fn($query) => $query
                ->where('is_primary', true)
                ->limit(1)])
            ->withCount('variants')
            ->with('variants.inventories')
            ->when($request->filled('status'), fn($query) => $query->where('status', $request->string('status')->value()))
            ->when($request->filled('category'), fn($query) => $query->where('category_id', $request->integer('category')))
            ->when(
                $request->string('visibility')->value() === 'hidden',
                fn($query) => $query->where('is_active', false),
            )
            ->when(
                $request->string('visibility')->value() === 'visible',
                fn($query) => $query->where('is_active', true),
            )
            ->when($search !== '', fn($query) => $query->where(
                fn($inner) => $inner
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%")
                    ->orWhere('search_text', 'like', "%{$search}%"),
            ))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.products', [
            'products' => $products,
            'statuses' => ProductStatus::cases(),
            'categories' => Category::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'filters' => [
                'search' => $search,
                'status' => $request->string('status')->value(),
                'category' => $request->string('category')->value(),
                'visibility' => $request->string('visibility')->value(),
            ],
            'counts' => [
                'total' => Product::query()->count(),
                'pending' => Product::query()->where('status', ProductStatus::Pending)->count(),
                'approved' => Product::query()->where('status', ProductStatus::Approved)->count(),
                'rejected' => Product::query()->where('status', ProductStatus::Rejected)->count(),
                'draft' => Product::query()->where('status', ProductStatus::Draft)->count(),
            ],
        ]);
    }

    /**
     * Publish or reject a vendor submission.
     *
     * Rejecting also hides the product so it can never surface in the catalogue, which
     * is what the API did when the React panel moderated it.
     */
    public function updateStatus(Request $request, Product $product): RedirectResponse
    {
        $status = ProductStatus::from($request->string('status')->value());

        $product->update([
            'status' => $status,
            'is_active' => $status === ProductStatus::Approved,
        ]);

        return back()->with('status', "“{$product->name}” is now {$status->value}.");
    }

    public function toggleVisibility(Request $request, Product $product): RedirectResponse
    {
        $product->update(['is_active' => ! $product->is_active]);

        return back()->with('status', $product->is_active
            ? "“{$product->name}” is visible in the catalogue."
            : "“{$product->name}” is hidden from the catalogue.");
    }

    public function update(UpdateProductRequest $request, Product $product): RedirectResponse
    {
        $product->update($request->validated());

        return back()->with('status', "Saved “{$product->name}”.");
    }

    public function destroy(Product $product): RedirectResponse
    {
        $name = $product->name;
        $product->delete();

        return back()->with('status', "“{$name}” was moved to the archive.");
    }

    /**
     * Store each uploaded file under public/products and record a ProductImage row.
     *
     * The seeders reference /products/<key>.webp for every demo listing, and a clone
     * rebuilds its database from those rows - the sqlite file itself is gitignored. So
     * when a listing still points at one of those paths and the file is missing, the
     * upload is written to exactly that name: the row keeps its path and a fresh clone
     * reseeds straight onto the artwork the merchant supplied.
     *
     * Anything beyond a missing slot becomes a new row named after the product, and a
     * file that already exists is never overwritten.
     *
     * @param  array<int, UploadedFile>  $files
     * @return int Number of uploads that were written.
     */
    private function attachUploadedImages(Product $product, array $files): int
    {
        $makePrimaryNext = $product->images()->count() === 0;
        $sort = (int) $product->images()->max('sort_order');
        $stored = 0;

        // Listings waiting for their picture: a committed path with no file behind it.
        $openSlots = $product->images()
            ->where('path', 'like', '/%')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->filter(fn(ProductImage $image) => ! CommittedImage::exists($image->path))
            ->values();

        foreach ($files as $file) {
            $slot = $openSlots->shift();

            $path = $slot === null
                ? CommittedImage::write($file, 'products', $this->freeImageStem($product))
                : CommittedImage::write($file, 'products', basename($slot->path));

            if ($path === null) {
                continue;
            }

            if ($slot !== null) {
                // Normally a no-op: the file simply appears at the path the row already
                // holds. It differs when GD could not decode the upload, which keeps the
                // original extension instead of the seeded .webp.
                $slot->update(['path' => $path]);
                $stored++;

                continue;
            }

            $product->images()->create([
                'path' => $path,
                'sort_order' => ++$sort,
                'is_primary' => $makePrimaryNext,
            ]);

            $makePrimaryNext = false;
            $stored++;
        }

        return $stored;
    }

    /**
     * Next unused public/products/<slug>[-n] name for this listing.
     *
     * The media form accepts up to twelve files, so twelve numbered attempts cover
     * every legitimate save; a thirteenth falls back to a random suffix rather than
     * clobbering an image that is already committed.
     */
    private function freeImageStem(Product $product): string
    {
        $base = $product->slug ?: 'product';

        for ($index = 1; $index <= 12; $index++) {
            $stem = $index === 1 ? $base : "{$base}-{$index}";

            if (! CommittedImage::exists("/products/{$stem}.webp")) {
                return $stem;
            }
        }

        return $base . '-' . Str::random(8);
    }

    /**
     * Remove an image row, and its file once nothing else points at that file.
     *
     * Two listings can share one committed path, so the file survives while another
     * row still references it and goes as soon as this row was the last one - an
     * operator who unticks a tile expects the picture to leave the folder too.
     * Rows on the legacy gitignored public disk were named per upload, so they are
     * always safe to remove.
     */
    private function deleteProductImage(ProductImage $image): void
    {
        $path = $image->path;
        $shared = ProductImage::query()->whereKeyNot($image->getKey())->where('path', $path)->exists();

        $image->delete();

        if ($shared) {
            return;
        }

        if (Str::startsWith($path, '/')) {
            CommittedImage::delete($path);

            return;
        }

        /** @var \Illuminate\Filesystem\FilesystemAdapter $disk */
        $disk = Storage::disk('public');
        $prefix = rtrim($disk->url(''), '/') . '/';

        if (Str::startsWith($path, $prefix)) {
            $relative = Str::after($path, $prefix);
        } elseif (! Str::startsWith($path, '/')) {
            $relative = $path;
        } else {
            $relative = null;
        }

        if ($relative !== null && $disk->exists($relative)) {
            $disk->delete($relative);
        }
    }
}
