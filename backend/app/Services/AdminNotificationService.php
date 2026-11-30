<?php

namespace App\Services;

use App\Enums\ContactMessageStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\ContactMessage;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Everything the bell in the admin top bar shows.
 *
 * The Blade layout renders this array on page load and `admin.notifications` returns
 * the identical array to the browser poller, so the two renderings cannot drift apart.
 * The panel used to keep a second, JavaScript-only copy of this markup that had no
 * endpoint to feed it.
 *
 * Orders are bounded twice, on purpose. The badge counts paid orders past the highest
 * id the viewer had reached when they last opened the bell, and that marker only ever
 * moves forward, so an unread order cannot age out of the badge unnoticed. The list is
 * a day of recent paid orders, read or not, each row tagged `unread`: a bell that
 * empties itself the moment it is opened leaves no proof the order ever arrived, which
 * reads as a broken notification. A badge counting every paid order since the store
 * opened is a badge people learn to ignore, which is worse than no badge at all.
 * Cancellation requests and enquiries sit outside both bounds on purpose: they keep
 * badging until somebody changes their status, because they are open tasks rather than
 * events.
 */
class AdminNotificationService
{
    /** Per-viewer read marker. Session-scoped, so two admins see two honest badges. */
    public const SEEN_KEY = 'admin_notifications_seen_order';

    /** Cap for a bell that has never been opened: a day, not the whole order history. */
    private const FRESH_HOURS = 24;

    /** Items listed per group; the count stays exact. */
    private const TAKE = 5;

    /**
     * @return array{badge: int, groups: array<string, array{count: int, items: list<array<string, mixed>>}>}
     */
    public function summary(User $user): array
    {
        $since = $this->seenOrderId();

        // Each group is counted and listed from its own fresh query: a Builder is not
        // safe to run as an aggregate and then reuse for a select.
        $orderCount = $this->paidSince($since)->count();
        $orderItems = $this->recentPaid()
            ->with('user:id,name')->latest('id')->limit(self::TAKE)->get()
            ->map(fn(Order $order): array => [
                'kind' => 'order',
                'tone' => 'success',
                'unread' => $order->id > $since,
                'title' => 'Order ' . $order->order_number . ' paid',
                'body' => ($order->user?->name ?? 'Guest') . ' · ' . format_price($order->grand_total),
                'time' => $order->created_at->diffForHumans(),
                'href' => route('admin.orders'),
            ])->all();

        $cancelCount = $this->openCancellations()->count();
        $cancelItems = $this->openCancellations()
            ->with('user:id,name')->latest('cancellation_requested_at')->limit(self::TAKE)->get()
            ->map(fn(Order $order): array => [
                'kind' => 'cancel',
                'tone' => 'danger',
                'unread' => true,
                'title' => 'Cancellation requested',
                'body' => ($order->user?->name ?? 'Guest') . ' · ' . $order->order_number,
                'time' => ($order->cancellation_requested_at ?? $order->created_at)->diffForHumans(),
                'href' => route('admin.orders', ['cancel' => 'requested']),
            ])->all();

        // Contact enquiries are answered on a super-admin-only screen, so a staff
        // badge must not count what that account cannot open.
        $contactCount = $user->isAdmin() ? $this->newMessages()->count() : 0;
        $contactItems = $user->isAdmin()
            ? $this->newMessages()->latest('id')->limit(self::TAKE)->get()
            ->map(fn(ContactMessage $message): array => [
                'kind' => 'mail',
                'tone' => 'info',
                'unread' => true,
                'title' => 'New message from ' . $message->name,
                'body' => $message->subject ?: Str::limit($message->message, 40),
                'time' => $message->created_at->diffForHumans(),
                'href' => route('admin.contact-messages'),
            ])->all()
            : [];

        return [
            'badge' => $orderCount + $cancelCount + $contactCount,
            'groups' => [
                'orders' => ['count' => $orderCount, 'items' => $orderItems],
                'cancellations' => ['count' => $cancelCount, 'items' => $cancelItems],
                'contacts' => ['count' => $contactCount, 'items' => $contactItems],
            ],
        ];
    }

    /**
     * Called when the bell is opened: every order that exists now has been shown.
     *
     * An id rather than a timestamp, because a timestamp stored at second precision
     * silently drops an order placed in the same second the bell was opened — and a
     * dropped notification never comes back, since the marker only moves forward.
     */
    public function markSeen(): void
    {
        session([self::SEEN_KEY => (string) Order::query()->max('id')]);
    }

    /**
     * @return Builder<Order>
     */
    private function paidSince(int $sinceId): Builder
    {
        return Order::query()
            ->where('payment_status', PaymentStatus::Paid)
            ->where('id', '>', $sinceId);
    }

    /**
     * Paid orders worth listing, read or not.
     *
     * @return Builder<Order>
     */
    private function recentPaid(): Builder
    {
        return Order::query()
            ->where('payment_status', PaymentStatus::Paid)
            ->where('created_at', '>', now()->subHours(self::FRESH_HOURS));
    }

    /**
     * @return Builder<Order>
     */
    private function openCancellations(): Builder
    {
        return Order::query()
            ->whereNotNull('cancellation_requested_at')
            ->where('status', '!=', OrderStatus::Cancelled);
    }

    /**
     * @return Builder<ContactMessage>
     */
    private function newMessages(): Builder
    {
        return ContactMessage::query()->where('status', ContactMessageStatus::New);
    }

    /**
     * The order id the viewer has caught up to, or the boundary a first visit should
     * pretend to have read.
     */
    private function seenOrderId(): int
    {
        $stored = session(self::SEEN_KEY);

        if (is_string($stored) && ctype_digit($stored)) {
            return (int) $stored;
        }

        // Never opened: show a day of orders rather than the whole history. The lowest
        // id still inside that window is the boundary, so a row whose created_at was
        // backdated cannot sit above it and hide the orders that really are new. With
        // no order inside the window at all, there is nothing fresh to report.
        $boundary = (int) Order::query()
            ->where('created_at', '>', now()->subHours(self::FRESH_HOURS))
            ->min('id');

        return $boundary > 0 ? $boundary - 1 : (int) Order::query()->max('id');
    }
}
