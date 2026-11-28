<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Key/value site settings edited from the admin panel (currency, order auto-delete).
 *
 * Values are cached because they are read on every storefront request through the
 * `setting()` helper, and only change through the panel.
 */
#[Fillable(['key', 'value'])]
class Setting extends Model
{
    use HasFactory;

    private const CACHE_KEY = 'site-settings';

    /**
     * @return array<string, string|null>
     */
    public static function cached(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, fn () => static::query()
            ->pluck('value', 'key')
            ->all());
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        return static::cached()[$key] ?? $default;
    }

    public static function put(string $key, ?string $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);

        Cache::forget(self::CACHE_KEY);
    }

    public static function forgetCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
