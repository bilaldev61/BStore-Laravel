<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Vendor;
use Database\Seeders\DemoProductSeeder;
use Database\Seeders\PhotographyDemoSeeder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The demo catalogue has to survive being browsed.
 *
 * The "All categories" panel and the round tile row both link sub-categories directly, so
 * a branch with no products opens an empty listing and a top level with no children simply
 * stops offering a drill-down. Those two states are invisible to every other test here,
 * which is why the shape of the seeded tree is asserted on its own.
 */
class DemoCategoryTreeTest extends TestCase
{
    use RefreshDatabase;

    private function seedCatalogue(): void
    {
        Vendor::factory()->create(['store_name' => 'BStore']);
        $this->seed(DemoProductSeeder::class);
        $this->seed(PhotographyDemoSeeder::class);
    }

    /**
     * Products filed at this category or any depth below it.
     *
     * @param  Collection<int, Category>  $all
     */
    private function subtreeSize(Category $node, Collection $all): int
    {
        $total = Product::query()->where('category_id', $node->id)->count();

        foreach ($all->where('parent_id', $node->id) as $child) {
            $total += $this->subtreeSize($child, $all);
        }

        return $total;
    }

    public function test_every_top_level_category_offers_a_drill_down(): void
    {
        $this->seedCatalogue();

        $parents = Category::query()->whereNull('parent_id')->get();
        $this->assertGreaterThan(1, $parents->count(), 'The demo tree should have more than one branch.');

        // A parent with no children renders as a leaf tile row of brands, which is fine on
        // its own but silently removes the second level from the navigation drawer.
        foreach ($parents as $parent) {
            $this->assertGreaterThan(
                0,
                $parent->children()->count(),
                "“{$parent->name}” has no sub-categories, so it is missing from the drill-down."
            );
        }
    }

    public function test_no_seeded_branch_leads_to_an_empty_listing(): void
    {
        $this->seedCatalogue();

        $all = Category::query()->get();

        foreach ($all as $node) {
            $this->assertGreaterThan(
                0,
                $this->subtreeSize($node, $all),
                "“{$node->name}” ({$node->slug}) links to a listing with no products."
            );
        }
    }

    public function test_a_parent_filter_returns_every_product_below_it(): void
    {
        $this->seedCatalogue();

        $parent = Category::query()->whereNull('parent_id')->whereHas('children')->firstOrFail();
        $childSlugs = $parent->children()->pluck('slug')->all();
        $expected = $this->subtreeSize($parent, Category::query()->get());

        $this->assertSame(
            $expected,
            $this->getJson('/api/v1/products?category=' . $parent->slug . '&per_page=100')->assertOk()->json('meta.total'),
            "Browsing “{$parent->name}” must include the products filed in its sub-categories."
        );

        // And each child is reachable on its own, which is what the drawer links do.
        foreach ($childSlugs as $slug) {
            $this->assertGreaterThan(
                0,
                $this->getJson('/api/v1/products?category=' . $slug)->assertOk()->json('meta.total'),
                "The sub-category {$slug} returned nothing."
            );
        }
    }

    public function test_re_seeding_rehangs_a_sub_category_that_lost_its_parent(): void
    {
        $this->seedCatalogue();

        // Named rather than picked by id: only the children DemoProductSeeder owns are
        // re-hung by it, and PhotographyDemoSeeder's cameras branch would not be.
        $child = Category::query()->where('slug', 'smartphones')->firstOrFail();
        $parentId = $child->parent_id;
        $child->update(['parent_id' => null]);
        $this->assertNull($child->fresh()->parent_id, 'The fixture should have detached the row.');

        // firstOrCreate returns the existing row untouched, so the seeder has to notice a
        // row that predates the nesting (or was made top-level in the admin panel) and
        // re-parent it, or the drawer loses that branch for good.
        $this->seed(DemoProductSeeder::class);

        $this->assertSame($parentId, $child->fresh()->parent_id);
        $this->assertSame(1, $child->fresh()->depth);
    }
}
