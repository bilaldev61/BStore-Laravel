<?php

namespace Database\Seeders\Concerns;

use App\Models\Category;

/**
 * Links demo categories to tile artwork that ships inside the repository.
 *
 * The companion of SeedsDemoLogos for the other two media roots: the panel writes
 * uploaded category images to public/categories/<slug>.webp and product photos to
 * public/products/<slug>.webp, which makes them tracked files a clone inherits. The
 * seeder cannot know which of those a merchant has supplied, so a category is given an
 * image only when its file is actually present.
 *
 * Seeding a path for a missing file would be worse than leaving it null: the storefront
 * would request a 404 and render a broken tile, while a null image falls through to the
 * bundled category cover in frontend/src/features/products/images.ts.
 */
trait SeedsDemoImages
{
    /**
     * Root-relative category tile path, or null when no artwork has been committed.
     */
    private function demoCategoryImagePath(string $slug): ?string
    {
        return $this->firstCommittedImage('categories', $slug);
    }

    /**
     * Point a category at its committed artwork.
     *
     * Done as an update rather than through the create attributes because firstOrCreate
     * leaves an existing row alone: artwork uploaded after the first seed would never be
     * picked up on the re-seed that follows.
     */
    private function linkCategoryImage(Category $category): void
    {
        $path = $this->demoCategoryImagePath($category->slug);

        if ($path !== null && $category->image !== $path) {
            $category->update(['image' => $path]);
        }
    }

    /**
     * Look for <directory>/<slug> in each supported extension, WebP first because that
     * is what the panel writes and what the committed demo artwork uses.
     */
    private function firstCommittedImage(string $directory, string $slug): ?string
    {
        foreach (['webp', 'png', 'jpg', 'jpeg'] as $extension) {
            $path = $directory . '/' . $slug . '.' . $extension;

            if (is_file(public_path($path))) {
                return '/' . $path;
            }
        }

        return null;
    }
}
