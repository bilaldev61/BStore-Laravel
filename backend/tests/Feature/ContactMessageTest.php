<?php

namespace Tests\Feature;

use App\Enums\ContactMessageStatus;
use App\Enums\UserRole;
use App\Models\ContactMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The storefront contact form and the admin Contact Messages screen.
 *
 * Covers the public submission (validation + honeypot) and the admin reply flow,
 * which marks the thread replied and stores who answered it.
 */
class ContactMessageTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
    }

    public function test_guest_can_submit_a_contact_message(): void
    {
        $response = $this->postJson('/api/v1/contact', [
            'name' => 'Ada Buyer',
            'email' => 'ada@example.com',
            'phone' => '+1 555 0100',
            'subject' => 'Delivery question',
            'message' => 'How long does nationwide delivery usually take?',
        ]);

        $response->assertCreated()->assertJsonPath('data.email', 'ada@example.com');

        $this->assertDatabaseHas('contact_messages', [
            'email' => 'ada@example.com',
            'status' => ContactMessageStatus::New->value,
        ]);
    }

    public function test_short_message_is_rejected(): void
    {
        $this->postJson('/api/v1/contact', [
            'name' => 'Ada',
            'email' => 'ada@example.com',
            'message' => 'hi',
        ])->assertStatus(422)->assertJsonValidationErrors('message');
    }

    public function test_honeypot_blocks_bots(): void
    {
        $this->postJson('/api/v1/contact', [
            'name' => 'Spam',
            'email' => 'spam@example.com',
            'message' => 'This is a perfectly long human message.',
            'company' => 'should-be-blank',
        ])->assertStatus(422)->assertJsonValidationErrors('company');

        $this->assertDatabaseCount('contact_messages', 0);
    }

    public function test_admin_can_view_and_reply(): void
    {
        $message = ContactMessage::create([
            'name' => 'Ada Buyer',
            'email' => 'ada@example.com',
            'message' => 'How long does nationwide delivery usually take?',
        ]);

        $this->actingAs($this->admin(), 'web')
            ->get(route('admin.contact-messages'))
            ->assertOk()
            ->assertSee('Ada Buyer');

        $this->actingAs($this->admin(), 'web')
            ->patch(route('admin.contact-messages.reply', $message), ['reply' => 'Usually 2 to 4 business days.'])
            ->assertRedirect();

        $message->refresh();
        $this->assertSame(ContactMessageStatus::Replied, $message->status);
        $this->assertSame('Usually 2 to 4 business days.', $message->reply);
        $this->assertNotNull($message->replied_at);
    }

    public function test_admin_can_archive_a_message(): void
    {
        $message = ContactMessage::create([
            'name' => 'Ada Buyer',
            'email' => 'ada@example.com',
            'message' => 'Just saying hello to the store team.',
        ]);

        $this->actingAs($this->admin(), 'web')
            ->patch(route('admin.contact-messages.status', $message), ['status' => ContactMessageStatus::Archived->value])
            ->assertRedirect();

        $this->assertSame(ContactMessageStatus::Archived, $message->fresh()->status);
    }
}
