<?php

namespace Tests\Feature;

use App\Enums\ContactMessageStatus;
use App\Enums\UserRole;
use App\Models\ContactMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The bell counter in the admin header.
 *
 * The badge is a small red pill, so a large count used to be printed in full and
 * pushed out of the circle. It now caps at "99+" while the dropdown header keeps the
 * exact figure, and both paths have to agree.
 */
class AdminNotificationBadgeTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Read the text actually rendered inside the badge element.
     */
    private function badge(string $html): ?string
    {
        $document = new \DOMDocument();
        libxml_use_internal_errors(true);
        $document->loadHTML($html);
        libxml_clear_errors();

        $nodes = (new \DOMXPath($document))->query('//span[@id="orderBadge"]');

        return $nodes->length === 0 ? null : trim($nodes->item(0)->textContent);
    }

    private function openPanel(): string
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        return $this->actingAs($admin, 'web')
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->getContent();
    }

    private function newEnquiries(int $count): void
    {
        for ($index = 0; $index < $count; $index++) {
            ContactMessage::query()->create([
                'name' => 'Buyer ' . ($index + 1),
                'email' => 'buyer' . $index . '@example.com',
                'message' => 'Is next-day delivery available?',
                'status' => ContactMessageStatus::New,
            ]);
        }
    }

    public function test_the_badge_shows_the_exact_count_while_it_fits(): void
    {
        $this->newEnquiries(7);

        $this->assertSame('7', $this->badge($this->openPanel()));
    }

    public function test_a_large_count_is_capped_instead_of_overflowing_the_badge(): void
    {
        $this->newEnquiries(127);

        $badge = $this->badge($this->openPanel());

        $this->assertSame('99+', $badge, 'Past 99 the badge must shorten rather than spill out of the circle.');
        $this->assertStringNotContainsString('127', $badge);
    }

    public function test_the_dropdown_header_still_reports_the_exact_total(): void
    {
        $this->newEnquiries(127);

        // Capping the badge must not hide the real number from the admin.
        $this->assertStringContainsString('127 New', $this->openPanel());
    }

    public function test_no_badge_is_rendered_before_the_first_notification(): void
    {
        $html = $this->openPanel();

        $this->assertStringContainsString('display: none;', $html);
        $this->assertNotContains('99+', [$this->badge($html)]);
    }
}
