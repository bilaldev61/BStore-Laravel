<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BrandEndpointTest extends TestCase
{
    use RefreshDatabase;

    public function test_brands_index_lists_only_brands_with_published_products(): void
    {
        $category = Category::factory()->create();
        $sold = Brand::query()->create(['name' => 'Sony', 'slug' => 'sony', 'is_active' => true]);
        $empty = Brand::query()->create(['name' => 'Ghostbrand', 'slug' => 'ghostbrand', 'is_active' => true]);
        Product::factory()->create(['category_id' => $category->id, 'brand_id' => $sold->id, 'is_active' => true]);

        $response = $this->getJson('/api/v1/brands')->assertOk();

        $slugs = array_column($response->json('data'), 'slug');
        $this->assertContains($sold->slug, $slugs);
        $this->assertNotContains($empty->slug, $slugs);
    }

    public function test_brands_can_be_scoped_to_a_category_including_descendants(): void
    {
        $root = Category::factory()->create(['slug' => 'cameras', 'name' => 'Cameras']);
        $child = Category::factory()->create(['slug' => 'mirrorless-cameras', 'name' => 'Mirrorless', 'parent_id' => $root->id]);
        $unrelated = Category::factory()->create(['slug' => 'kitchen']);

        $sony = Brand::query()->create(['name' => 'Sony', 'slug' => 'sony', 'is_active' => true]);
        $nikon = Brand::query()->create(['name' => 'Nikon', 'slug' => 'nikon', 'is_active' => true]);
        $other = Brand::query()->create(['name' => 'Blendtec', 'slug' => 'blendtec', 'is_active' => true]);

        // Sony sits on the parent, Nikon on the child, so both belong to the "cameras" tree.
        Product::factory()->create(['category_id' => $root->id, 'brand_id' => $sony->id, 'is_active' => true]);
        Product::factory()->create(['category_id' => $child->id, 'brand_id' => $nikon->id, 'is_active' => true]);
        Product::factory()->create(['category_id' => $unrelated->id, 'brand_id' => $other->id, 'is_active' => true]);

        $cameraSlugs = array_column(
            $this->getJson('/api/v1/brands?category=cameras')->assertOk()->json('data'),
            'slug',
        );
        $this->assertEqualsCanonicalizing([$sony->slug, $nikon->slug], $cameraSlugs);

        // Only Nikon's brand sells inside the mirrorless sub-category.
        $mirrorlessSlugs = array_column(
            $this->getJson('/api/v1/brands?category=mirrorless-cameras')->assertOk()->json('data'),
            'slug',
        );
        $this->assertSame([$nikon->slug], $mirrorlessSlugs);
    }

    public function test_unknown_category_returns_no_brands(): void
    {
        $this->getJson('/api/v1/brands?category=does-not-exist')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_brand_logos_reach_the_storefront_as_absolute_urls(): void
    {
        $category = Category::factory()->create();
        $shapes = [
            ['Sony', 'sony', '/brands/sony.webp'],
            ['Canon', 'canon', 'brands/canon.png'],
            ['Ghostbrand', 'ghostbrand', null],
        ];

        foreach ($shapes as [$name, $slug, $logoPath]) {
            $brand = Brand::query()->create([
                'name' => $name,
                'slug' => $slug,
                'logo_path' => $logoPath,
                'is_active' => true,
            ]);
            Product::factory()->create(['category_id' => $category->id, 'brand_id' => $brand->id, 'is_active' => true]);
        }

        $logos = collect($this->getJson('/api/v1/brands')->assertOk()->json('data'))
            ->keyBy('slug')
            ->map(fn(array $brand) => $brand['logo']);

        // A root-relative demo path is served from the origin's public directory and an
        // upload from the public disk behind /storage. Both must arrive absolute, because
        // the storefront runs on its own port and cannot resolve a bare path. Artwork
        // that was never uploaded stays null so the tile renders its placeholder glyph
        // rather than the favicon product_image_url() falls back to.
        $this->assertStringStartsWith('http', $logos['sony']);
        $this->assertStringEndsWith('/brands/sony.webp', $logos['sony']);
        $this->assertStringEndsWith('/storage/brands/canon.png', $logos['canon']);
        $this->assertNull($logos['ghostbrand']);
    }
}
