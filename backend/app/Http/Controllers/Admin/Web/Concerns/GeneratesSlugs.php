<?php

namespace App\Http\Controllers\Admin\Web\Concerns;

use App\Support\Slug;
use Illuminate\Database\Eloquent\Model;

/**
 * Slug generation for the taxonomy screens of the admin panel.
 *
 * Mirrors what the admin API did: a slug is derived from the name only when the admin
 * leaves it blank, so a stable URL can be pinned before a rename, and a collision gets a
 * numeric suffix instead of throwing a uniqueness error.
 */
trait GeneratesSlugs
{
    /**
     * @param  class-string<Model>  $modelClass
     */
    private function uniqueSlug(string $modelClass, string $name, string $source, ?Model $record = null): string
    {
        $base = Slug::make($name, $source);
        $slug = $base;
        $counter = 1;

        while ($modelClass::query()
            ->where('slug', $slug)
            ->when($record !== null, fn ($query) => $query->whereKeyNot($record->getKey()))
            ->exists()
        ) {
            $slug = $base.'-'.(++$counter);
        }

        return $slug;
    }
}
