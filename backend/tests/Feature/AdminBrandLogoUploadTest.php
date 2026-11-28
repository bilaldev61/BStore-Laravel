<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Brand;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Brand logos are committed artwork, not throwaway uploads.
 *
 * AdminWebBrandController writes them into public/brands with a name derived from the
 * brand, which is what lets a git clone carry them and lets the demo seeders resolve them
 * by name. Those guarantees only hold while the write target and the naming stay pinned,
 * so they are asserted here rather than assumed.
 *
 * A 1x1 PNG is used instead of a fake upload so the extension is guessed from real file
 * content, the same way it is in the running application.
 */
class AdminBrandLogoUploadTest extends TestCase
{
    use RefreshDatabase;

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

        parent::tearDown();
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->actingAs($admin, 'web');

        return $admin;
    }

    /**
     * @return UploadedFile
     */
    private function png(string $clientName): UploadedFile
    {
        $path = storage_path('tmp/' . $clientName);
        File::put($path, base64_decode(self::PNG));
        $this->written[] = $path;

        // The fifth argument puts the upload in testing mode, which skips the http-upload
        // check the framework would otherwise fail on a hand-made file path.
        return new UploadedFile($path, $clientName, null, null, true);
    }

    private function tracked(string $filename): string
    {
        $path = public_path('brands/' . $filename);
        $this->written[] = $path;

        return $path;
    }

    public function test_an_uploaded_logo_lands_in_the_committed_public_directory(): void
    {
        $this->admin();

        $response = $this->post(route('admin.brands.store'), [
            'name' => 'Sony',
            'logo' => $this->png('my-logo-file.png'),
        ]);

        $response->assertSessionHasNoErrors();

        // Not a hashed name on the gitignored public disk, and not the client filename:
        // a name derived from the brand is what makes the path predictable enough for the
        // seeders to reference and for git to review.
        $this->assertSame('/brands/sony.png', Brand::query()->value('logo_path'));
        $this->assertFileExists($this->tracked('sony.png'));
    }

    public function test_re_uploading_the_same_format_does_not_delete_the_logo_just_written(): void
    {
        $this->admin();

        $this->post(route('admin.brands.store'), ['name' => 'Canon', 'logo' => $this->png('one.png')]);
        $brand = Brand::query()->where('name', 'Canon')->firstOrFail();

        // Both uploads resolve to brands/canon.png, so the cleanup of the superseded file
        // has to notice it is the same path. Deleting it unconditionally, as the hashed
        // naming allowed, would discard the file that was just saved.
        $this->patch(route('admin.brands.update', $brand), ['name' => 'Canon', 'logo' => $this->png('two.png')]);

        $this->assertSame('/brands/canon.png', $brand->fresh()->logo_path);
        $this->assertFileExists($this->tracked('canon.png'));
    }

    public function test_a_file_that_is_not_an_image_is_rejected_before_anything_is_written(): void
    {
        $this->admin();

        $payload = "<?php echo 'owned';";
        $path = storage_path('tmp/shell.php');
        File::put($path, $payload);
        $this->written[] = $path;

        $response = $this->post(route('admin.brands.store'), [
            'name' => 'Evilbrand',
            'logo' => new UploadedFile($path, 'shell.php', 'application/x-php', null, true),
        ]);

        $response->assertSessionHasErrors('logo');
        $this->assertDatabaseMissing('brands', ['name' => 'Evilbrand']);
        $this->assertFileDoesNotExist(public_path('brands/evilbrand.php'));
        $this->assertFileDoesNotExist(public_path('brands/evilbrand.png'));
    }

    public function test_the_brands_table_shows_the_uploaded_logo_instead_of_the_initial(): void
    {
        $this->admin();

        $this->post(route('admin.brands.store'), ['name' => 'Panasonic', 'logo' => $this->png('front.png')]);
        $logo = $this->tracked('panasonic.png');

        // Compiled and rendered, not just stored: this is the only place the root-relative
        // path is resolved by product_image_url() inside Blade, and the row template also
        // calls Str::slug() for the upload hint.
        $html = $this->get(route('admin.brands'))->assertOk()->getContent();

        // Matched on the path rather than a literal origin because the host comes from
        // APP_URL, which differs between the demo environment and CI.
        $this->assertMatchesRegularExpression('#<img class="thumb" src="[^"]*/brands/panasonic\.png"#', $html);
        $this->assertStringNotContainsString('>P</span>', $html);
        $this->assertFileExists($logo);
    }

    public function test_deleting_a_brand_removes_its_committed_logo(): void
    {
        $this->admin();

        $this->post(route('admin.brands.store'), ['name' => 'Nikon', 'logo' => $this->png('nikon.png')]);
        $brand = Brand::query()->where('name', 'Nikon')->firstOrFail();
        $logo = $this->tracked('nikon.png');
        $this->assertFileExists($logo);

        $this->delete(route('admin.brands.destroy', $brand))->assertSessionHasNoErrors();

        // A logo left behind in a tracked directory is orphaned bytes in every future clone,
        // which is the cost the old storage-disk behaviour never had to pay.
        $this->assertDatabaseMissing('brands', ['id' => $brand->id]);
        $this->assertFileDoesNotExist($logo);
    }
}
