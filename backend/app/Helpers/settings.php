<?php

use App\Models\Setting;

/**
 * Site settings edited from the admin panel.
 *
 * Lives in a composer `files` autoload entry so Blade and the API resources can call
 * it as a plain function. Falls back to the given default when the settings table has
 * not been migrated yet, which keeps `migrate --fresh` and the test suite running.
 */
if (! function_exists('setting')) {
    function setting(string $key, ?string $default = null): ?string
    {
        try {
            return Setting::get($key, $default);
        } catch (Throwable) {
            return $default;
        }
    }
}

if (! function_exists('setting_bool')) {
    function setting_bool(string $key, bool $default = false): bool
    {
        $value = setting($key, $default ? '1' : '0');

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
}

if (! function_exists('setting_int')) {
    function setting_int(string $key, int $default = 0): int
    {
        $value = setting($key);

        return $value === null || $value === '' ? $default : (int) $value;
    }
}

if (! function_exists('site_name')) {
    /**
     * The marketplace brand name, used in the panel and on the storefront.
     *
     * Reads from the site_name setting (admin-editable), falling back to
     * config('app.name') before the setting has been seeded.
     */
    function site_name(): string
    {
        return setting('site_name') ?: (string) config('app.name');
    }
}

if (! function_exists('store_name')) {
    /**
     * @deprecated Use site_name() instead. Kept as alias for any missed references.
     */
    function store_name(): string
    {
        return site_name();
    }
}
