<?php

namespace Database\Seeders;

use App\Enums\ProductStatus;
use App\Models\Attribute;
use App\Models\AttributeValue;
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

class DemoProductSeeder extends Seeder
{
    use SeedsDemoLogos;
    use SeedsDemoImages;

    /**
     * Top-level catalogue categories, slug => name.
     *
     * @var array<string, string>
     */
    private const CATEGORIES = [
        'mobile' => 'Mobile & Gadgets',
        'laptop' => 'Laptops & Computers',
        'home' => 'Home & Kitchen',
        'fashion' => 'Fashion & Apparel',
        'beauty' => 'Beauty & Health',
        'sport' => 'Sports & Travel',
    ];

    /**
     * Second level of the tree, parent slug => child slug => name.
     *
     * Every branch here carries at least one product, because the "All categories" panel
     * links these slugs directly and an empty one opens a blank listing. Cameras is
     * deliberately absent: PhotographyDemoSeeder owns that branch and its four children.
     *
     * @var array<string, array<string, string>>
     */
    private const SUBCATEGORIES = [
        'mobile' => [
            'smartphones' => 'Smartphones',
            'mobile-audio' => 'Audio',
            'wearables' => 'Wearables & Accessories',
        ],
        'laptop' => [
            'ultrabooks' => 'Ultrabooks',
            'convertibles' => '2-in-1 & Convertibles',
            'tablets' => 'Tablets',
        ],
        'home' => [
            'kitchen-appliances' => 'Kitchen Appliances',
            'furniture' => 'Furniture',
            'home-decor' => 'Home Decor',
        ],
        'fashion' => [
            'shoes' => 'Shoes',
            'watches' => 'Watches',
            'eyewear' => 'Eyewear',
            'clothing' => 'Clothing',
            'bags' => 'Bags',
        ],
        'beauty' => [
            'fragrance' => 'Fragrance',
            'makeup' => 'Makeup',
            'skincare' => 'Skincare',
        ],
        'sport' => [
            'ball-sports' => 'Ball Sports',
            'racket-sports' => 'Racket Sports',
            'bat-and-glove' => 'Bat & Glove',
        ],
    ];

    /**
     * @var list<array{0: string, 1: string, 2: string, 3: string, 4: int, 5: ?int}>
     *
     * Index 1 is the sub-category slug, so a product is always filed at the deepest level
     * it belongs to. ProductFilter resolves a top-level slug to its whole subtree, which is
     * why the parent listings are still populated.
     *
     * Amounts are US dollars, priced close to what the real equivalents retail
     * for so the demo storefront reads sensibly. Index 4 is the selling price
     * and index 5 the higher struck-through list price, or null for no offer.
     *
     * Brands are the real manufacturers of each kind of goods, so a logo dropped in
     * at public/brands/<slug>.webp is guaranteed to depict the product it sits on.
     * SeedsDemoLogos links logo_path only when that file exists, and the admin upload
     * names the file from the brand, so both halves agree on the same filename.
     *
     * The brand and the price both follow the item actually photographed in
     * public/products/<slug>.webp, so a card never prints one maker's name over
     * another's product at another maker's price.
     */
    private const PRODUCTS = [
        // Mobile & Gadgets.
        ['iphone', 'smartphones', 'Apple', 'Flagship smartphone 256GB', 899, 999],
        ['android-phone', 'smartphones', 'Realme', 'Mid-range android phone 128GB', 429, 499],
        ['headphones-max', 'mobile-audio', 'Sony', 'Wireless noise-cancelling over-ear headphones', 279, 329],
        ['earbuds', 'mobile-audio', 'JBL', 'Wireless earbuds with charging case', 99, 129],
        ['smartwatch', 'wearables', 'Apple', 'AMOLED smartwatch with heart-rate sensor', 249, 299],
        ['power-bank', 'wearables', 'Apple', 'Magnetic wireless battery pack', 99, null],

        // Laptops & Computers.
        ['laptop-pro', 'ultrabooks', 'Apple', '14-inch laptop 16GB RAM 512GB SSD', 1299, 1449],
        ['laptop-ultra', 'ultrabooks', 'Dell', '13-inch ultralight laptop 512GB', 1499, 1649],
        ['laptop-flip', 'convertibles', 'Lenovo', '14-inch 2-in-1 convertible with stylus', 899, null],
        ['laptop-dual', 'convertibles', 'Asus', '15-inch dual-screen creator laptop', 1799, 1999],
        ['tablet-pen', 'tablets', 'Samsung', '12-inch pen tablet', 649, 749],
        ['tablet-mini', 'tablets', 'Apple', '8-inch compact tablet 64GB', 499, 549],

        // Home & Kitchen.
        ['blender', 'kitchen-appliances', 'Ninja', 'Professional blender with glass jar', 89, null],
        ['microwave', 'kitchen-appliances', 'Panasonic', '25L solo microwave oven', 129, null],
        ['office-chair', 'furniture', 'IKEA', 'Ergonomic executive office chair', 259, null],
        ['sofa', 'furniture', 'IKEA', 'Three-seater fabric sofa', 749, 899],
        ['table-lamp', 'home-decor', 'Philips', 'Dimmable LED bedside table lamp', 59, 79],
        ['plant-pot', 'home-decor', 'IKEA', 'Ceramic plant pot with drainage tray', 32, null],

        // Fashion & Apparel.
        ['sneakers', 'shoes', 'Reebok', 'White casual sneakers', 79, null],
        ['high-top', 'shoes', 'Jordan', 'Leather high-top sneakers', 129, 149],
        ['leather-watch', 'watches', 'Fossil', 'Chronograph watch with leather strap', 149, 189],
        ['sunglasses', 'eyewear', 'Ray-Ban', 'Polarised UV400 square sunglasses', 149, 189],
        ['plaid-shirt', 'clothing', 'Zara', 'Flannel plaid overshirt', 69, null],
        ['handbag', 'bags', 'Prada', 'Structured leather handbag', 1190, 1450],

        // Beauty & Health.
        ['perfume', 'fragrance', 'Dior', 'Women\'s floral eau de parfum 100ml', 145, 175],
        ['perfume-noir', 'fragrance', 'Chanel', 'Women\'s signature eau de parfum 50ml', 155, 190],
        ['lipstick', 'makeup', 'MAC', 'Long-lasting matte lipstick', 18, null],
        ['eyeshadow', 'makeup', 'Maybelline', '16-shade eyeshadow palette', 34, 45],
        ['body-lotion', 'skincare', 'Vaseline', 'Men\'s fast-absorbing body lotion 400ml', 22, null],
        ['body-wash', 'skincare', 'Olay', 'Creamy hydrating body wash', 16, 21],

        // Sports & Travel.
        ['basketball', 'ball-sports', 'Wilson', 'Official size 7 basketball', 28, 36],
        ['football', 'ball-sports', 'Adidas', 'Stitched match football size 5', 39, 49],
        ['volleyball', 'ball-sports', 'Mikasa', 'Indoor volleyball', 42, null],
        ['tennis-racket', 'racket-sports', 'Wilson', 'Professional tennis racket', 169, null],
        ['cricket-bat', 'bat-and-glove', 'SG', 'English willow cricket bat', 189, 229],
        ['baseball-glove', 'bat-and-glove', 'Rawlings', 'Leather baseball glove 11.5 inch', 95, null],
    ];

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('Demo products may only be seeded in local or testing environments.');
        }

        $vendor = Vendor::query()->firstOrFail();

        $categories = [];
        foreach (self::CATEGORIES as $slug => $name) {
            $categories[$slug] = Category::query()->firstOrCreate(
                ['slug' => $slug],
                ['name' => $name, 'is_active' => true],
            );

            $this->linkCategoryImage($categories[$slug]);
        }

        // Children are keyed by their own slug so the product loop below addresses the
        // deepest level directly, and a parent lookup stays available to callers that only
        // know the top-level slug.
        foreach (self::SUBCATEGORIES as $parentSlug => $children) {
            $parentId = $categories[$parentSlug]->id;

            foreach ($children as $slug => $name) {
                $category = Category::query()->firstOrCreate(
                    ['slug' => $slug],
                    ['name' => $name, 'is_active' => true, 'parent_id' => $parentId],
                );

                // firstOrCreate never edits a row it found, so a sub-category created by an
                // older run of this seeder, or made top-level in the admin panel, is re-hung
                // here rather than left orphaned at depth 0. The model derives `depth` from
                // parent_id and cascades it to any grandchildren.
                if ($category->parent_id !== $parentId) {
                    $category->update(['parent_id' => $parentId]);
                }

                $this->linkCategoryImage($category);

                $categories[$slug] = $category;
            }
        }

        foreach (self::PRODUCTS as $index => [$image, $categorySlug, $brandName, $name, $price, $oldPrice]) {
            if (
                Product::withTrashed()->where('slug', $image)->exists()
                || ProductVariant::withTrashed()->where('sku', 'DEMO-' . str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT))->exists()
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
                'sku' => 'DEMO-' . str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT),
                'weight_grams' => 500,
                'is_active' => true,
            ]);

            VendorInventory::query()->create([
                'vendor_id' => $vendor->id,
                'variant_id' => $variant->id,
                'price' => $oldPrice ?? $price,
                'sale_price' => $oldPrice === null ? null : $price,
                'quantity' => 25,
                'reserved_quantity' => 0,
                'is_available' => true,
            ]);
        }

        $this->seedLinenCoat($vendor, $categories['clothing']);
    }

    private function seedLinenCoat(Vendor $vendor, Category $category): void
    {
        $slug = 'linen-coat';
        $skus = ['DEMO-LINEN-BEIGE', 'DEMO-LINEN-WHITE', 'DEMO-LINEN-OLIVE'];

        if (
            Product::withTrashed()->where('slug', $slug)->exists()
            || ProductVariant::withTrashed()->whereIn('sku', $skus)->exists()
        ) {
            return;
        }

        $name = 'Relaxed-fit linen coat';

        $brand = Brand::query()->firstOrCreate(
            ['slug' => 'brand-' . md5('Zara')],
            ['name' => 'Zara', 'is_active' => true, 'logo_path' => $this->demoLogoPath('Zara')],
        );

        $color = Attribute::query()->firstOrCreate(
            ['slug' => 'color'],
            ['name' => 'Color'],
        );

        $product = Product::query()->create([
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'vendor_id' => $vendor->id,
            'name' => $name,
            'slug' => $slug,
            'description' => $name . ' with an easy cut; available in beige, white and olive.',
            'status' => ProductStatus::Approved,
            'is_active' => true,
        ]);

        /**
         * @var list<array{0: string, 1: string, 2: string, 3: string}>
         */
        $colors = [
            ['beige', 'Beige', '#C6A36A', 'DEMO-LINEN-BEIGE'],
            ['white', 'White', '#F4F1EA', 'DEMO-LINEN-WHITE'],
            ['olive', 'Olive', '#5B5A32', 'DEMO-LINEN-OLIVE'],
        ];

        foreach ($colors as $index => [$key, $label, $hex, $sku]) {
            $value = AttributeValue::query()->firstOrCreate(
                ['attribute_id' => $color->id, 'value' => $label],
                ['color_code' => $hex],
            );

            $variant = ProductVariant::query()->create([
                'product_id' => $product->id,
                'sku' => $sku,
                'weight_grams' => 620,
                'is_active' => true,
            ]);
            $variant->attributeValues()->attach($value->id, ['attribute_id' => $color->id]);

            ProductImage::query()->create([
                'product_id' => $product->id,
                'variant_id' => $variant->id,
                'path' => "/products/linen-coat-{$key}.webp",
                'alt' => "{$name} in {$label}",
                'sort_order' => $index,
                'is_primary' => $index === 0,
            ]);

            VendorInventory::query()->create([
                'vendor_id' => $vendor->id,
                'variant_id' => $variant->id,
                'price' => 149,
                'sale_price' => 119,
                'quantity' => 18,
                'reserved_quantity' => 0,
                'is_available' => true,
            ]);
        }
    }
}
