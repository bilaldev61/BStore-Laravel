<?php

namespace Tests\Feature;

use App\Enums\ContactMessageStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\ContactMessage;
use App\Models\Order;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The bell feed behind the admin top bar.
 *
 * Two things used to be wrong here: the badge counted every paid order the store had
 * ever taken, which is a number people learn to ignore, and the JavaScript that was
 * meant to refresh it returned before it ever connected. The feed is polled now, and
 * what still counts as new is measured from the moment the viewer last opened the
 * bell — per session, so one admin clearing the badge cannot silence a teammate's.
 */
class AdminNotificationTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
    }

    private function staff(): User
    {
        return User::factory()->create(['role' => UserRole::Staff, 'is_active' => true]);
    }

    private function order(int $daysAgo = 0, PaymentStatus $paid = PaymentStatus::Paid): Order
    {
        $order = Order::factory()->create(['payment_status' => $paid]);

        if ($daysAgo > 0) {
            // Backdating changes which side of the first-visit window an order falls on,
            // so an age is stated outright instead of waiting for a day to pass.
            $order->forceFill(['created_at' => now()->subDays($daysAgo)])->save();
        }

        return $order;
    }

    private function enquiry(string $subject = 'Bulk pricing'): ContactMessage
    {
        return ContactMessage::create([
            'name' => 'Waleed',
            'email' => 'waleed@example.com',
            'subject' => $subject,
            'message' => 'Do you offer trade discounts?',
            'status' => ContactMessageStatus::New,
        ]);
    }

    public function test_a_guest_gets_a_redirect_rather_than_a_feed(): void
    {
        $this->get(route('admin.notifications'))->assertRedirect(route('admin.login'));

        $this->post(route('admin.notifications.seen'))->assertRedirect(route('admin.login'));
    }

    public function test_the_badge_counts_only_paid_orders_newer_than_the_read_marker(): void
    {
        $this->order(daysAgo: 5);

        $this->actingAs($this->admin(), 'web')
            ->get(route('admin.notifications'))
            ->assertOk()
            ->assertJsonPath('badge', 0)
            ->assertJsonPath('groups.orders.count', 0);

        $fresh = $this->order();

        $this->actingAs($this->admin(), 'web')
            ->get(route('admin.notifications'))
            ->assertOk()
            ->assertJsonPath('badge', 1)
            ->assertJsonStructure([
                'badge',
                'groups' => [
                    'orders' => ['count', 'items'],
                    'cancellations' => ['count', 'items'],
                    'contacts' => ['count', 'items'],
                ],
            ])
            ->assertJsonPath('groups.orders.items.0.kind', 'order')
            ->assertJsonPath('groups.orders.items.0.tone', 'success')
            ->assertJsonFragment(['title' => 'Order ' . $fresh->order_number . ' paid']);
    }

    public function test_opening_the_bell_acks_the_orders_it_just_showed(): void
    {
        // Both orders are created inside the same second as the POST below. A marker
        // held to a second-resolution timestamp would drop them into a gap it can never
        // step back over, which is how an order ends up never badging at all.
        $this->order();
        $this->order();

        $admin = $this->admin();

        $this->actingAs($admin, 'web')
            ->get(route('admin.notifications'))
            ->assertJsonPath('badge', 2);

        $this->actingAs($admin, 'web')
            ->post(route('admin.notifications.seen'))
            ->assertOk()
            ->assertJsonPath('badge', 0);

        // The marker moved with it: the next order is new again, the two before it are not.
        $this->actingAs($admin, 'web')
            ->get(route('admin.notifications'))
            ->assertJsonPath('badge', 0);

        $this->order();

        $this->actingAs($admin, 'web')
            ->get(route('admin.notifications'))
            ->assertJsonPath('badge', 1);
    }

    public function test_the_marker_belongs_to_a_session_not_to_the_role(): void
    {
        $this->order();

        $first = $this->admin();
        $second = $this->admin();

        $this->actingAs($first, 'web')->post(route('admin.notifications.seen'))->assertOk();

        $this->actingAs($first, 'web')
            ->get(route('admin.notifications'))
            ->assertJsonPath('badge', 0);

        // A teammate on their own browser: same role, empty session store, so the badge
        // they get is the honest one rather than whatever the first admin dismissed.
        $this->app['session']->driver()->flush();

        $this->actingAs($second, 'web')
            ->get(route('admin.notifications'))
            ->assertJsonPath('badge', 1);
    }

    public function test_an_acknowledged_order_stays_listed_and_dims_instead_of_vanishing(): void
    {
        // This is the complaint the badge alone cannot answer: after opening the bell the
        // panel looks like the order was never announced. The badge tracks unread, the
        // list keeps the last day of paid orders and flags which rows were read.
        $order = $this->order();
        $admin = $this->admin();

        $this->actingAs($admin, 'web')
            ->get(route('admin.notifications'))
            ->assertJsonPath('badge', 1)
            ->assertJsonPath('groups.orders.items.0.unread', true);

        $this->actingAs($admin, 'web')
            ->post(route('admin.notifications.seen'))
            ->assertOk()
            ->assertJsonPath('badge', 0)
            ->assertJsonPath('groups.orders.count', 0)
            ->assertJsonPath('groups.orders.items.0.unread', false)
            ->assertJsonFragment(['title' => 'Order ' . $order->order_number . ' paid']);
    }

    public function test_the_layout_renders_a_read_order_dimmed_as_well(): void
    {
        $order = $this->order();
        $admin = $this->admin();
        Vendor::factory()->create(['user_id' => $admin->id]);

        $this->actingAs($admin, 'web')->post(route('admin.notifications.seen'))->assertOk();

        $this->actingAs($admin, 'web')
            ->get(route('admin.products'))
            ->assertOk()
            ->assertSee('notif-read', false)
            ->assertSee('Order ' . $order->order_number . ' paid');
    }

    public function test_a_cancellation_badges_until_somebody_handles_it(): void
    {
        $order = $this->order(daysAgo: 3, paid: PaymentStatus::Pending);
        $order->forceFill(['cancellation_requested_at' => now()->subDays(2)])->save();

        $admin = $this->admin();

        $response = $this->actingAs($admin, 'web')->get(route('admin.notifications'));
        $response->assertJsonPath('badge', 1)
            ->assertJsonPath('groups.cancellations.items.0.kind', 'cancel')
            ->assertJsonPath('groups.cancellations.items.0.tone', 'danger');

        // Opening the bell acknowledges orders, not open tasks: the request is still
        // waiting for a decision, so it keeps badging.
        $this->actingAs($admin, 'web')
            ->post(route('admin.notifications.seen'))
            ->assertJsonPath('badge', 1);

        $order->forceFill(['status' => OrderStatus::Cancelled])->save();

        $this->actingAs($admin, 'web')
            ->get(route('admin.notifications'))
            ->assertJsonPath('badge', 0);
    }

    public function test_staff_is_not_offered_enquiries_they_cannot_open(): void
    {
        $this->enquiry();

        $this->actingAs($this->admin(), 'web')
            ->get(route('admin.notifications'))
            ->assertJsonPath('badge', 1)
            ->assertJsonPath('groups.contacts.items.0.kind', 'mail')
            ->assertJsonFragment(['href' => route('admin.contact-messages')]);

        // admin.contact-messages sits behind admin.super, so counting it for staff would
        // badge them onto a screen that answers with a redirect.
        $this->actingAs($this->staff(), 'web')
            ->get(route('admin.notifications'))
            ->assertOk()
            ->assertJsonPath('badge', 0)
            ->assertJsonPath('groups.contacts.items', []);
    }

    public function test_staff_still_hear_about_paid_orders(): void
    {
        $this->order();
        // Unpaid, so it reaches the badge once: as an open cancellation only.
        $order = $this->order(daysAgo: 2, paid: PaymentStatus::Pending);
        $order->forceFill(['cancellation_requested_at' => now()])->save();

        $this->actingAs($this->staff(), 'web')
            ->get(route('admin.notifications'))
            ->assertJsonPath('badge', 2)
            ->assertJsonPath('groups.orders.count', 1)
            ->assertJsonPath('groups.cancellations.count', 1);
    }

    public function test_the_layout_renders_the_bell_for_both_tiers(): void
    {
        Vendor::factory()->create(['user_id' => $this->admin()->id]);
        $this->order();

        // The poller needs the bell markup on a staff screen exactly as much as on an
        // admin one; this is what the missing #settings-toggle used to prevent by
        // aborting the whole script block.
        foreach ([$this->admin(), $this->staff()] as $user) {
            $this->actingAs($user, 'web')
                ->get(route('admin.products'))
                ->assertOk()
                ->assertSee('notifIconTemplates', false)
                ->assertSee('/admin/notifications', false);
        }
    }

    public function test_a_staff_page_ships_every_hook_the_top_bar_script_wires(): void
    {
        Vendor::factory()->create(['user_id' => $this->admin()->id]);

        $staff = $this->actingAs($this->staff(), 'web')
            ->get(route('admin.products'))
            ->assertOk();

        // Sign-out lives inside the profile menu and the bell sits beside it: the script
        // has to reach both, so both have to be in the document.
        foreach (['id="profileToggle"', 'id="profileMenu"', 'id="bellToggle"', 'id="logoutModal"'] as $hook) {
            $staff->assertSee($hook, false);
        }

        // And Settings genuinely is absent for this tier, which is why every hook that
        // touches it is guarded rather than assumed.
        $staff->assertDontSee('id="settings-toggle"', false);
    }
}
