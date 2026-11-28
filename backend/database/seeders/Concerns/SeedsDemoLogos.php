<?php

namespace Database\Seeders\Concerns;

use Illuminate\Support\Str;

/**
 * Links demo brands to logo artwork that ships inside the repository.
 *
 * AdminWebBrandController writes uploaded logos to public/brands/<slug>.<extension>, which
 * makes them ordinary tracked files: they travel with a clone and survive a re-seed. A
 * seeder cannot know which of those a merchant has supplied, so each brand is pointed at
 * its expected file only when that file is actually present.
 *
 * Seeding a path for a missing file would be worse than leaving it null. The storefront
 * tile would request a 404 and render a broken image, while a null logo falls back to the
 * placeholder glyph.
 */
trait SeedsDemoLogos
{
    /**
     * Root-relative logo path for a brand, or null when no artwork has been committed.
     */
    private function demoLogoPath(string $brandName): ?string
    {
        $slug = Str::slug($brandName);

        // WebP is the recommended format, but an uploaded PNG or JPG is just as committed
        // and should not be ignored because of its extension.
        foreach (['webp', 'png', 'jpg', 'jpeg'] as $extension) {
            $path = 'brands/' . $slug . '.' . $extension;

            if (is_file(public_path($path))) {
                return '/' . $path;
            }
        }

        return null;
    }
}
