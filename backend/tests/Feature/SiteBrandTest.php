<?php

namespace Tests\Feature;

use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Site branding is owned by the admin-editable `site_name` setting, not by any
 * single vendor record, so the SPA header/footer, the admin panel and the
 * `site_name()` helper all resolve the same value.
 */
class SiteBrandTest extends TestCase
{
    use RefreshDatabase;

    public function test_site_endpoint_returns_the_configured_brand(): void
    {
        Setting::put('site_name', 'Harbor Goods');

        config(['app.name' => 'Fallback Brand']);

        $this->getJson('/api/v1/site')
            ->assertOk()
            ->assertJsonPath('data.name', 'Harbor Goods');
    }

    public function test_site_endpoint_falls_back_to_the_application_name(): void
    {
        config(['app.name' => 'Fallback Brand']);

        $this->assertNull(Setting::get('site_name'));

        $this->getJson('/api/v1/site')
            ->assertOk()
            ->assertJsonPath('data.name', 'Fallback Brand');
    }

    public function test_helper_reads_the_setting_and_tracks_updates(): void
    {
        config(['app.name' => 'Fallback Brand']);

        $this->assertSame('Fallback Brand', site_name());

        Setting::put('site_name', 'Nova General Store');

        $this->assertSame('Nova General Store', site_name());
    }

    public function test_deprecated_alias_resolves_to_the_site_brand(): void
    {
        Setting::put('site_name', 'Harbor Goods');

        $this->assertSame(site_name(), store_name());
    }
}
