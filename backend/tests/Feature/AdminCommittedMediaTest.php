<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Http\Resources\ProductResource;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use GdImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Product photos and category tiles are committed artwork, not throwaway uploads.
 *
 * The sqlite database is gitignored, so a clone rebuilds it from the seeders: a listing
 * only keeps its picture if the file behind it is tracked too. AdminWebProductController
 * and AdminWebCategoryController therefore write into public/ instead of the gitignored
 * public storage disk, and a product upload fills the seeded slot it was uploaded for
 * rather than inventing a path no clone will ever reference.
 *
 * These tests write into the real public directory - that is the guarantee under test -
 * and remove every file they create in tearDown().
 */
class AdminCommittedMediaTest extends TestCase
{
    use RefreshDatabase;

    /** A real 1x1 transparent PNG, so GD has something to decode and re-encode. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    /**
     * Paths created inside the repository working tree, removed in tearDown().
     *
     * @var list<string>
     */
    private array $written = [];

    protected function tearDown(): void
    {
        foreach ($this->written as $path) {
            File::delete($path);
        }

        $this->written = [];

        // The panel picks the numbered names itself, so the exact paths a run produced are
        // not known in advance. Every file this suite creates carries the qoder- prefix, which
        // makes the sweep below safe and leaves nothing behind in a tracked directory.
        foreach (['products', 'categories'] as $directory) {
            foreach (File::glob(public_path($directory) . '/qoder-*') as $path) {
                File::delete($path);
            }
        }

        parent::tearDown();
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->actingAs($admin, 'web');

        return $admin;
    }

    private function png(string $clientName): UploadedFile
    {
        $path = storage_path('tmp/' . $clientName);
        File::put($path, base64_decode(self::PNG));
        $this->written[] = $path;

        // The fifth argument puts the upload in testing mode, which skips the http-upload
        // check the framework would otherwise fail on a hand-made file path.
        return new UploadedFile($path, $clientName, null, null, true);
    }

    /**
     * An indexed PNG with a transparent background, built the way an exporter writes one:
     * imagecreate() produces a palette image, imagecreatetruecolor() does not. Logo
     * downloads, PNG-8 exports and screenshots all arrive like this.
     */
    private function palettePng(string $clientName): UploadedFile
    {
        $image = imagecreate(40, 30);
        $background = imagecolorallocate($image, 255, 255, 255);
        imagefilledrectangle($image, 10, 5, 30, 25, imagecolorallocate($image, 200, 30, 30));
        imagecolortransparent($image, $background);

        $path = storage_path('tmp/' . $clientName);
        imagepng($image, $path, 9);
        $this->written[] = $path;

        return new UploadedFile($path, $clientName, null, null, true);
    }

    /**
     * Register a path the test expects the panel to write, and return it.
     */
    private function tracked(string $relative): string
    {
        $path = public_path($relative);
        $this->written[] = $path;

        return $path;
    }

    public function test_an_upload_fills_the_seeded_slot_instead_of_inventing_a_path(): void
    {
        $this->admin();

        $product = Product::factory()->create(['slug' => 'qoder-a7-iv']);
        $product->images()->create(['path' => '/products/qoder-a7-iv.webp', 'is_primary' => true]);
        $target = $this->tracked('products/qoder-a7-iv.webp');
        $this->assertFileDoesNotExist($target);

        $this->post(route('admin.products.media', $product), ['images' => [$this->png('4K Action Camera.png')]])
            ->assertSessionHas('status');

        // The row keeps the path the seeder already used, so a clone that reseeds lands on
        // this file without needing the database row from this machine.
        $this->assertSame('/products/qoder-a7-iv.webp', $product->images()->value('path'));
        $this->assertSame(1, $product->images()->count());
        $this->assertFileExists($target);
        $this->assertSame(IMAGETYPE_WEBP, (int) getimagesize($target)[2]);
    }

    public function test_an_indexed_png_upload_is_converted_instead_of_failing(): void
    {
        $this->admin();

        $product = Product::factory()->create(['slug' => 'qoder-logo', 'name' => 'Qoder Cut-Out Logo']);

        // imagewebp() refuses palette images: it warns, returns true and writes nothing at
        // all, so this upload used to end in a 500 page rather than a stored picture.
        $this->post(route('admin.products.media', $product), ['images' => [$this->palettePng('cut-out-logo.png')]])
            ->assertSessionHas('status', 'Images for “Qoder Cut-Out Logo” were updated: 1 image added.');

        $target = $this->tracked('products/qoder-logo.webp');
        $this->assertFileExists($target);
        $this->assertSame(IMAGETYPE_WEBP, (int) getimagesize($target)[2]);

        // The single transparent palette index has to become a real alpha channel, or a
        // cut-out logo comes back with a solid white box behind it.
        $decoded = imagecreatefromstring((string) File::get($target));
        $this->assertInstanceOf(GdImage::class, $decoded);
        $this->assertSame(127, imagecolorsforindex($decoded, imagecolorat($decoded, 0, 0))['alpha']);
    }

    public function test_the_flash_message_says_how_many_images_changed(): void
    {
        $this->admin();

        $product = Product::factory()->create(['slug' => 'qoder-flash', 'name' => 'Qoder Flash Kit']);

        $this->post(route('admin.products.media', $product), [
            'images' => [$this->png('one.png'), $this->png('two.png')],
        ])->assertSessionHas('status', 'Images for “Qoder Flash Kit” were updated: 2 images added.');

        $this->tracked('products/qoder-flash.webp');
        $this->tracked('products/qoder-flash-2.webp');

        // Saving an empty form reports the same "were updated" as saving four photos
        // unless the message counts, which is no confirmation at all.
        $this->post(route('admin.products.media', $product))
            ->assertSessionHas('status', 'No image changes were saved for “Qoder Flash Kit”.');
    }

    public function test_extra_uploads_are_numbered_and_never_overwrite_committed_art(): void
    {
        $this->admin();

        $product = Product::factory()->create(['slug' => 'qoder-kit']);
        $existing = $this->tracked('products/qoder-kit.webp');
        File::put($existing, 'committed demo artwork');

        $this->post(route('admin.products.media', $product), [
            'images' => [$this->png('one.png'), $this->png('two.png')],
        ])->assertSessionHas('status');

        $this->assertSame('committed demo artwork', File::get($existing));
        $this->assertSame(
            ['/products/qoder-kit-2.webp', '/products/qoder-kit-3.webp'],
            $product->images()->orderBy('id')->pluck('path')->all(),
        );
    }

    public function test_removing_a_committed_image_deletes_the_file_nothing_else_uses(): void
    {
        $this->admin();

        $product = Product::factory()->create(['slug' => 'qoder-keep']);
        $image = $product->images()->create(['path' => '/products/qoder-keep.webp', 'is_primary' => true]);
        $file = $this->tracked('products/qoder-keep.webp');
        File::put($file, 'uploaded artwork');

        $this->post(route('admin.products.media', $product), ['remove_images' => [$image->id]])
            ->assertSessionHas('status');

        // Unticking a tile used to unlink the row and keep the bytes, so public/products
        // slowly filled with pictures no listing referenced any more.
        $this->assertDatabaseMissing('product_images', ['id' => $image->id]);
        $this->assertFileDoesNotExist($file);
    }

    public function test_removing_an_image_another_listing_still_shows_keeps_the_file(): void
    {
        $this->admin();

        $first = Product::factory()->create(['slug' => 'qoder-shared-a']);
        $second = Product::factory()->create(['slug' => 'qoder-shared-b']);
        $image = $first->images()->create(['path' => '/products/qoder-shared.webp', 'is_primary' => true]);
        $other = $second->images()->create(['path' => '/products/qoder-shared.webp', 'is_primary' => true]);
        $file = $this->tracked('products/qoder-shared.webp');
        File::put($file, 'one file, two listings');

        $this->post(route('admin.products.media', $first), ['remove_images' => [$image->id]])
            ->assertSessionHas('status');

        // Deleting here would leave the second listing rendering a broken thumbnail.
        $this->assertDatabaseMissing('product_images', ['id' => $image->id]);
        $this->assertDatabaseHas('product_images', ['id' => $other->id]);
        $this->assertFileExists($file);
    }

    public function test_a_category_tile_is_written_to_the_committed_directory_by_slug(): void
    {
        $this->admin();

        $this->post(route('admin.categories.store'), ['name' => 'Qoder Lighting', 'image' => $this->png('studio kit.png')])
            ->assertSessionHasNoErrors();

        $category = Category::query()->where('name', 'Qoder Lighting')->firstOrFail();
        $file = $this->tracked('categories/qoder-lighting.webp');

        $this->assertSame('/categories/qoder-lighting.webp', $category->image);
        $this->assertFileExists($file);
        $this->assertSame(IMAGETYPE_WEBP, (int) getimagesize($file)[2]);
    }

    public function test_replacing_a_category_tile_keeps_the_file_and_removing_it_deletes_it(): void
    {
        $this->admin();

        $category = Category::factory()->create(['name' => 'Qoder Tripods', 'slug' => 'qoder-tripods']);
        $file = $this->tracked('categories/qoder-tripods.webp');

        $this->patch(route('admin.categories.update', $category), ['image' => $this->png('one.png')])
            ->assertSessionHasNoErrors();
        $this->assertSame('/categories/qoder-tripods.webp', $category->fresh()->image);
        $this->assertFileExists($file);

        // Both uploads resolve to the same deterministic name, so the cleanup of the
        // superseded file has to notice it is the path that was just written.
        $this->patch(route('admin.categories.update', $category), ['image' => $this->png('two.png')])
            ->assertSessionHasNoErrors();
        $this->assertFileExists($file);

        $this->patch(route('admin.categories.update', $category), ['remove_image' => '1'])
            ->assertSessionHasNoErrors();

        // public/categories holds nothing but panel artwork, so removing the tile can
        // delete the file: no clone or other listing depends on it.
        $this->assertNull($category->fresh()->image);
        $this->assertFileDoesNotExist($file);
    }

    public function test_the_categories_index_renders_with_the_committed_upload_hint(): void
    {
        $this->admin();

        Category::factory()->create(['name' => 'Qoder Lighting', 'slug' => 'qoder-lighting']);

        // The create form and the edit drawer are static markup, so the wording about where
        // the file goes must not lean on a variable that only exists inside the table loop.
        $this->get(route('admin.categories'))
            ->assertOk()
            ->assertSee('public/categories', false);
    }

    public function test_the_product_api_resolves_a_committed_path_to_a_url_the_storefront_can_load(): void
    {
        $product = Product::factory()->create(['is_active' => true]);
        $product->images()->create(['path' => '/products/qoder-phone.webp', 'is_primary' => true]);

        $payload = ProductResource::make($product->load('images'))->resolve();
        $path = (string) $payload['images'][0]['path'];

        // The column stores a root-relative path; the API must hand the React storefront an
        // absolute URL, because that origin cannot serve backend/public itself.
        $this->assertStringStartsWith('http', $path);
        $this->assertStringEndsWith('/products/qoder-phone.webp', $path);
    }
}
