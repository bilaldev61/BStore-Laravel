<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Builds URL slugs that survive non-Latin scripts.
 *
 * Laravel's `Str::slug` transliterates through an ASCII map and drops every
 * letter it cannot map, so a name written in a non-Latin script comes out
 * empty or unreadable. This helper keeps the letters as they are and only
 * collapses punctuation and spacing into single dashes.
 */
class Slug
{
    /**
     * Turn a display name into a slug, falling back to the given default when
     * nothing usable is left.
     */
    public static function make(string $value, string $fallback = ''): string
    {
        // Everything that is not a letter or a digit becomes a separator, so
        // spaces, dashes and punctuation all collapse into a single dash.
        $slug = preg_replace('/[^\p{L}\p{N}]+/u', '-', $value) ?? '';

        return Str::lower(trim($slug, '-')) ?: $fallback;
    }
}
