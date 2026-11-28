<?php

/**
 * Presentation helpers for money, shared by the storefront API and the admin panel.
 *
 * They live in a composer `files` autoload entry so Blade can call them as plain
 * functions. Amounts are stored as whole currency units, and the code and symbol come
 * from the Currency screen of the panel (site settings), with US dollars as the
 * default so a fresh install renders before any setting is saved.
 */
if (! function_exists('currency_code')) {
    function currency_code(): string
    {
        return setting('currency_code', 'USD');
    }
}

if (! function_exists('currency_symbol')) {
    function currency_symbol(): string
    {
        return setting('currency_symbol', '$');
    }
}

if (! function_exists('format_price')) {
    function format_price(float|int|null $price, int $decimals = 2): string
    {
        return currency_symbol().number_format((float) $price, $decimals);
    }
}
