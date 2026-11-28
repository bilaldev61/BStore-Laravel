<?php

namespace Tests\Unit;

use App\Support\Slug;
use Illuminate\Support\Str;
use PHPUnit\Framework\TestCase;

/**
 * `Slug::make()` deliberately diverges from Laravel's `Str::slug()`, which
 * transliterates through an ASCII map and drops letters it cannot map. That
 * difference is the whole point of the helper, so it needs coverage.
 */
class SlugTest extends TestCase
{
    public function test_ordinary_names_slug_as_expected(): void
    {
        $this->assertSame('home-appliance-hub', Slug::make('Home Appliance Hub'));
    }

    public function test_punctuation_and_repeated_separators_collapse_into_one_dash(): void
    {
        $this->assertSame('mega-sale', Slug::make('  Mega!! -- Sale... '));
    }

    public function test_letters_that_english_has_no_equivalent_for_are_kept_not_dropped(): void
    {
        // Str::slug() transliterates these, so the two helpers disagree on purpose.
        $this->assertSame('café-montréal', Slug::make('Café Montréal'));
        $this->assertSame('cafe-montreal', Str::slug('Café Montréal'));
    }

    public function test_digits_survive_and_lead_or_trail_separators_are_trimmed(): void
    {
        $this->assertSame('store-123', Slug::make('!!! Store 123 ???'));
    }

    public function test_the_fallback_is_used_when_nothing_letter_like_is_left(): void
    {
        $this->assertSame('store', Slug::make('*** ???', 'store'));
        $this->assertSame('', Slug::make('*** ???'));
    }
}
