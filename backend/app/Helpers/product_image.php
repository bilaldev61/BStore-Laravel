<?php

use Illuminate\Support\Str;

if (! function_exists('product_image_url')) {
    /**
     * Resolve a stored image path to a URL the admin (Laravel) origin can render.
     *
     * Handles the three shapes kept in the images table:
     *  - absolute URLs (uploads saved via the public disk)  -> used as-is
     *  - root-relative frontend paths like /products/x.webp -> served from the
     *    Laravel origin's public/ directory (demo images are copied there)
     *  - bare public-disk paths like products/x.png         -> storage/ URL
     *
     * Falls back to the favicon when no image is set.
     */
    function product_image_url(?string $path, ?string $fallback = null): string
    {
        $fallback ??= asset('favicon.ico');

        if (blank($path)) {
            return $fallback;
        }

        if (Str::startsWith($path, ['http://', 'https://'])) {
            return $path;
        }

        if (Str::startsWith($path, '/')) {
            return asset(ltrim($path, '/'));
        }

        return asset('storage/' . $path);
    }
}
