<?php

namespace App\Support;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Writes panel uploads into the committed part of the public directory.
 *
 * Anything under backend/public is an ordinary tracked file, so artwork a merchant
 * adds through the admin panel travels with the repository and is present for anyone
 * who clones it. That is deliberately not the "public" storage disk: that one is
 * gitignored, so every upload made through the panel would have to be recreated by
 * each person who clones the project.
 *
 * Images are re-encoded as WebP with their alpha channel kept, which matches the
 * format of the committed demo artwork and keeps tracked binaries small. Indexed
 * files are promoted to truecolor first, and a file GD cannot decode is copied
 * through unchanged rather than dropped.
 */
final class CommittedImage
{
    /**
     * Longest side of a stored image, so a 6000-pixel phone photo cannot bloat
     * the repository.
     */
    private const MAX_EDGE = 1400;

    private const QUALITY = 85;

    /**
     * Write `<directory>/<stem>.webp` under the public directory.
     *
     * Returns the root-relative path product_image_url() serves, or null when the
     * write failed. The stem comes from a slug or an existing seeded filename, never
     * from the client, so it cannot carry a path traversal.
     */
    public static function write(UploadedFile $file, string $directory, string $stem): ?string
    {
        $stem = self::safeStem($stem);

        if ($stem === null) {
            return null;
        }

        $directory = trim($directory, '/');
        $disk = Storage::disk('committed');
        $webp = self::toWebp($file);

        if ($webp !== null) {
            $path = $directory . '/' . $stem . '.webp';

            return $disk->put($path, $webp) ? '/' . $path : null;
        }

        $path = $directory . '/' . $stem . '.' . self::fallbackExtension($file);

        return $disk->put($path, file_get_contents($file->getRealPath())) ? '/' . $path : null;
    }

    /**
     * True when a root-relative path such as /products/a7-iv.webp has its file on
     * the committed disk. A missing one is a listing still waiting for artwork.
     */
    public static function exists(string $rootRelativePath): bool
    {
        return Storage::disk('committed')->exists(ltrim($rootRelativePath, '/'));
    }

    /**
     * Remove a committed file by root-relative path. Callers must be sure the file
     * is panel artwork and not demo art another listing still points at.
     */
    public static function delete(string $rootRelativePath): void
    {
        Storage::disk('committed')->delete(ltrim($rootRelativePath, '/'));
    }

    /**
     * Reject anything that could escape its directory and keep names filesystem-safe.
     *
     * A stem may arrive with the extension still attached - a seeded slot such as
     * /products/a7-iv.webp is addressed by its basename - and re-encoding must not
     * turn it into a7-iv.webp.webp.
     */
    private static function safeStem(string $stem): ?string
    {
        $stem = basename($stem);
        $stem = preg_replace('/\.(webp|png|jpe?g|gif)$/i', '', $stem) ?? '';
        $stem = preg_replace('/[^\p{L}\p{N}._-]+/u', '', $stem) ?? '';

        return $stem !== '' && ! str_starts_with($stem, '.') ? $stem : null;
    }

    /**
     * Extension for the copy-through path, where the image could not be decoded.
     */
    private static function fallbackExtension(UploadedFile $file): string
    {
        return $file->guessExtension() ?: 'img';
    }

    /**
     * Decode, scale down and re-encode as WebP bytes. Null when GD cannot read it.
     */
    private static function toWebp(UploadedFile $file): ?string
    {
        $source = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));

        if (! $source instanceof GdImage) {
            return null;
        }

        $image = self::downscale(self::promoteToTruecolor($source));
        imagesavealpha($image, true);

        ob_start();
        // Suppressed on purpose. GD reports some inputs it cannot write with a warning
        // while still returning true, and an uncaught warning becomes a 500 page here
        // instead of the copy-through fallback the caller depends on.
        $written = @imagewebp($image, null, self::QUALITY);
        $bytes = (string) ob_get_clean();

        // No imagedestroy(): GdImage is reference counted since PHP 8.0 and the call is
        // a deprecated no-op on 8.5.
        return $written && $bytes !== '' ? $bytes : null;
    }

    /**
     * Turn an indexed image into a truecolor one, in place, and hand it back.
     *
     * A PNG saved with a palette - PNG-8 exports, most screenshots, plenty of
     * downloaded logos - decodes to an indexed GdImage, and imagewebp() refuses those:
     * it warns "Palette image not supported by webp", returns true, and writes nothing
     * at all. Promoting the palette maps its single transparent index onto a real
     * alpha channel, so a cut-out logo survives the re-encode instead of gaining a
     * solid background.
     */
    private static function promoteToTruecolor(GdImage $image): GdImage
    {
        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        return $image;
    }

    private static function downscale(GdImage $image): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, self::MAX_EDGE / max($width, $height));

        if ($scale >= 1) {
            return $image;
        }

        $target = imagecreatetruecolor(max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));

        // Blend off and alpha saved, or transparent pixels would be filled in black.
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagefill($target, 0, 0, imagecolorallocatealpha($target, 0, 0, 0, 127));
        imagecopyresampled($target, $image, 0, 0, 0, 0, imagesx($target), imagesy($target), $width, $height);

        return $target;
    }
}
