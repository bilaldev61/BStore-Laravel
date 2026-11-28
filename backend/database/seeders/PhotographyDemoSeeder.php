<?php

namespace Database\Seeders;

use App\Enums\ProductStatus;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\Vendor;
use App\Models\VendorInventory;
use Database\Seeders\Concerns\SeedsDemoLogos;
use Database\Seeders\Concerns\SeedsDemoImages;
use Illuminate\Database\Seeder;

/**
 * Demonstrates the nested category navigation the storefront drill-down uses:
 * a top-level "Cameras" category, its sub-categories, and the brands sold in
 * each. Idempotent, and only runnable in local/testing like the other demo data.
 */
class PhotographyDemoSeeder extends Seeder
{
    use SeedsDemoLogos;
    use SeedsDemoImages;

    private const ROOT = ['slug' => 'cameras', 'name' => 'Cameras'];

    /** @var array<string, string> sub-category slug => name */
    private const SUBCATEGORIES = [
        'mirrorless-cameras' => 'Mirrorless Cameras',
        'dslr-cameras' => 'DSLR Cameras',
        'action-cameras' => 'Action Cameras',
        'other-cameras' => 'Other Cameras',
    ];

    /**
     * @var list<array{0: string, 1: string, 2: string, 3: string, 4: int, 5: int|null}>
     * [slug, subcategorySlug, brandName, name, price, oldPrice]
     *
     * Amounts are US dollars, set close to the real street price of each body.
     * Index 5 is the higher struck-through list price, or null for no offer.
     */
    private const PRODUCTS = [
        ['a7-iv', 'mirrorless-cameras', 'Sony', 'Sony Alpha 7 IV mirrorless body', 2498, 2699],
        ['eos-r6', 'mirrorless-cameras', 'Canon', 'Canon EOS R6 Mark II mirrorless body', 2399, null],
        ['z6-iii', 'mirrorless-cameras', 'Nikon', 'Nikon Z6 III mirrorless body', 2199, null],
        ['lumix-s5', 'mirrorless-cameras', 'Panasonic', 'Panasonic LUMIX S5 II mirrorless body', 1899, null],
        ['d850', 'dslr-cameras', 'Nikon', 'Nikon D850 DSLR body', 2799, null],
        ['eos-90d', 'dslr-cameras', 'Canon', 'Canon EOS 90D DSLR body', 1299, null],
        ['action-4k', 'action-cameras', 'Sony', 'Waterproof 4K action camera', 199, 249],
        ['instant-cam', 'other-cameras', 'Panasonic', 'Instant film camera bundle', 129, null],
    ];

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('Demo photography data may only be seeded in local or testing environments.');
        }

        $vendor = Vendor::query()->firstOrFail();

        $root = Category::query()->firstOrCreate(['slug' => self::ROOT['slug']], [
            'name' => self::ROOT['name'],
            'is_active' => true,
        ]);

        $categories = ['cameras' => $root];
        foreach (self::SUBCATEGORIES as $slug => $name) {
            $categories[$slug] = Category::query()->firstOrCreate(
                ['slug' => $slug],
                ['name' => $name, 'parent_id' => $root->id, 'is_active' => true],
            );
        }

        // Tile artwork uploaded through the panel lands in public/categories, which a
        // clone inherits even though the database row that pointed at it does not ship.
        foreach ($categories as $category) {
            $this->linkCategoryImage($category);
        }

        foreach (self::PRODUCTS as $index => [$image, $categorySlug, $brandName, $name, $price, $oldPrice]) {
            if (
                Product::withTrashed()->where('slug', $image)->exists()
                || ProductVariant::withTrashed()->where('sku', 'DEMO-' . str_pad((string) (900 + $index), 3, '0', STR_PAD_LEFT))->exists()
            ) {
                continue;
            }

            $brand = Brand::query()->firstOrCreate(
                ['slug' => 'brand-' . md5($brandName)],
                ['name' => $brandName, 'is_active' => true, 'logo_path' => $this->demoLogoPath($brandName)],
            );

            $product = Product::query()->create([
                'category_id' => $categories[$categorySlug]->id,
                'brand_id' => $brand->id,
                'vendor_id' => $vendor->id,
                'name' => $name,
                'slug' => $image,
                'description' => $name . ' — demo product for the storefront.',
                'status' => ProductStatus::Approved,
                'is_active' => true,
            ]);

            ProductImage::query()->create([
                'product_id' => $product->id,
                'path' => "/products/{$image}.webp",
                'alt' => $name,
                'sort_order' => 0,
                'is_primary' => true,
            ]);

            $variant = ProductVariant::query()->create([
                'product_id' => $product->id,
                'sku' => 'DEMO-' . str_pad((string) (900 + $index), 3, '0', STR_PAD_LEFT),
                'weight_grams' => 700,
                'is_active' => true,
            ]);

            VendorInventory::query()->create([
                'vendor_id' => $vendor->id,
                'variant_id' => $variant->id,
                'price' => $oldPrice ?? $price,
                'sale_price' => $oldPrice === null ? null : $price,
                'quantity' => 20,
                'reserved_quantity' => 0,
                'is_available' => true,
            ]);
        }
    }
}
